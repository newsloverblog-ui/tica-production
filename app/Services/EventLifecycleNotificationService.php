<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Event\Booking;
use App\Support\LifecycleMailCatalog;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Throwable;

class EventLifecycleNotificationService
{
    public function start(Event $event): ?CarbonInterface
    {
        try {
            if (($event->date_type ?: 'single') === 'multiple') {
                $value = $event->dates()->orderBy('start_date_time')->value('start_date_time');
                return $value ? Carbon::parse($value) : null;
            }

            return $event->start_date
                ? Carbon::parse(trim($event->start_date . ' ' . ($event->start_time ?: '00:00:00')))
                : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function notifyDateChanged(Event $event, ?CarbonInterface $oldStart, ?array $updatedSessions = null, ?int $changeId = null): int
    {
        $event->refresh()->loadMissing('information');
        $newStart = $this->start($event);
        if (!$newStart) return 0;

        $eventName = $event->information->title ?? 'Your event';
        $slug = $event->information->slug ?? 'event';
        $dedupe = $changeId === null
            ? 'updated:'.($event->updated_at?->toIso8601String() ?: now()->toIso8601String())
            : 'schedule-update:'.$changeId;
        $queued = 0;

        Booking::query()
            ->where('event_id', $event->id)
            ->whereIn('paymentStatus', ['completed', 'free', '1'])
            ->whereNotNull('email')
            ->orderBy('id')
            ->chunkById(100, function ($bookings) use ($event, $eventName, $slug, $oldStart, $newStart, $updatedSessions, $dedupe, &$queued): void {
                foreach ($bookings as $booking) {
                    $previous = $oldStart;
                    $current = $newStart;
                    if ($updatedSessions !== null) {
                        $previous = $booking->event_date ? ($updatedSessions[FullDateTime($booking->event_date)] ?? null) : null;
                        if (!$previous) {
                            continue;
                        }
                        $current = Carbon::parse($booking->event_date);
                    }
                    $dateChanged = $previous && !$previous->equalTo($current);
                    $delivery = app(LifecycleMailService::class)->queueSafely(
                        LifecycleMailCatalog::BUYER_EVENT_DATE_CHANGED,
                        $booking->email,
                        [
                            'event_name' => $eventName,
                            'event_image' => \App\Support\PublicImage::flyer($event->thumbnail),
                            'ticket_quantity' => $booking->quantity,
                            'order_reference' => $booking->order_reference,
                            'old_date' => $previous?->format('D, j M Y · g:i A'),
                            'new_date' => $current->format('D, j M Y · g:i A'),
                            'event_date' => $current->format('D, j M Y · g:i A'),
                            'event_venue' => trim(collect([
                                $event->information->address ?? null,
                                $event->information->city ?? null,
                                $event->information->state ?? null,
                            ])->filter()->implode(', ')) ?: ($event->event_type === 'online' ? 'Online' : 'See event page'),
                            'change_summary' => $dateChanged ? 'The event date or time changed.' : 'The organizer updated the event details.',
                            'refund_deadline' => $current->copy()->subDay()->format('D, j M Y · g:i A'),
                            'event_url' => route('event.details', [$slug, $event->id]),
                            'refund_url' => url('/customer/booking/details/' . $booking->id),
                        ],
                        $booking,
                        [],
                        $dedupe
                    );
                    if ($delivery) $queued++;
                }
            });

        return $queued;
    }
}
