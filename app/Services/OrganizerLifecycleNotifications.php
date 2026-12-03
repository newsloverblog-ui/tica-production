<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Event\Booking;
use App\Models\Organizer;
use App\Support\LifecycleMailCatalog;
use Illuminate\Support\Facades\Schema;

class OrganizerLifecycleNotifications
{
    public function __construct(private readonly LifecycleMailService $mail)
    {
    }

    public function welcome(Organizer $organizer): void
    {
        $active = (int) $organizer->status === 1;
        $this->mail->queueSafely(LifecycleMailCatalog::ORGANIZER_WELCOME, $organizer->email, [
            'first_name' => $organizer->username,
            'pending_approval' => !$active,
            'dashboard_url' => $active ? url('/dashboard') : null,
        ], $organizer);
    }

    public function eventAdded(Event $event): void
    {
        if (!$event->organizer_id || !Schema::hasTable('application_mail_deliveries')) {
            return;
        }

        $event->loadMissing(['organizer', 'information']);
        if (!$event->organizer) {
            return;
        }

        $published = (int) $event->status === 1;
        $content = $event->information;
        $this->mail->queueSafely(
            $published ? LifecycleMailCatalog::ORGANIZER_EVENT_PUBLISHED : LifecycleMailCatalog::ORGANIZER_EVENT_ADDED,
            $event->organizer->email,
            [
                'event_title' => $content?->title ?: 'Your event',
                'event_url' => $published && $content?->slug ? route('event.details', [$content->slug, $event->id]) : null,
                'share_url' => route('tica.edit', ['id' => $event->id]),
            ],
            $event
        );
    }

    public function sale(Booking $booking): void
    {
        if (!$booking->organizer_id || (float) $booking->price + (float) $booking->tax <= 0
            || !in_array(strtolower((string) $booking->paymentStatus), ['1', 'paid', 'completed'], true)
            || !Schema::hasTable('application_mail_deliveries')) {
            return;
        }

        $booking->loadMissing(['organizer', 'event']);
        $email = mb_strtolower(trim((string) $booking->organizer?->email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $symbol = $booking->currencySymbol ?: $booking->currencyText ?: '₦';
        $money = static fn (float $amount): string => $symbol . number_format($amount, 2);
        $units = $booking->ticketUnits()->count();
        $this->mail->queueOnce(LifecycleMailCatalog::ORGANIZER_NEW_SALE, $email, [
            'first_name' => $booking->organizer->username,
            'event_title' => $booking->event?->title ?: 'Your event',
            'order_reference' => $booking->order_reference,
            'ticket_count' => $units ?: $booking->quantity,
            'gross_amount' => $money((float) $booking->price + (float) $booking->tax),
            'net_amount' => $money(max(0, (float) $booking->price - (float) $booking->commission)),
            'booking_url' => route('organizer.event_booking.details', ['id' => $booking->id]),
        ], $booking);
    }
}
