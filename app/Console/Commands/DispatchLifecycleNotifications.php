<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\Event\Booking;
use App\Models\Organizer;
use App\Models\PaymentIntent;
use App\Models\TicketReservation;
use App\Services\BookingCompletionUrlService;
use App\Services\EventLifecycleNotificationService;
use App\Services\LifecycleMailService;
use App\Services\MailTemplateService;
use App\Support\LifecycleMailCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DispatchLifecycleNotifications extends Command
{
    protected $signature = 'notifications:dispatch-lifecycle {--mode=hourly : hourly, join, daily, or weekly}';
    protected $description = 'Queue due buyer and organiser lifecycle notifications';

    public function handle(): int
    {
        if (!Schema::hasTable('application_mail_deliveries')) {
            $this->warn('The mail delivery ledger has not been migrated.');
            return self::FAILURE;
        }

        $mode = strtolower((string) $this->option('mode'));
        if (!in_array($mode, ['hourly', 'join', 'daily', 'weekly'], true)) {
            $this->error('Mode must be hourly, join, daily, or weekly.');
            return self::INVALID;
        }

        $count = match ($mode) {
            'hourly' => $this->dispatchHourly(),
            'join' => $this->dispatchOnlineLinks(),
            default => $this->dispatchSummaries($mode),
        };
        $this->info("Queued {$count} lifecycle notification(s).");
        return self::SUCCESS;
    }

    private function dispatchHourly(): int
    {
        $count = $this->dispatchPendingPaymentReminders();
        $this->scheduledEvents()->with(['information', 'organizer', 'tickets'])
            ->chunkById(100, function ($events) use (&$count): void {
                foreach ($events as $event) {
                    if ($this->hasSessionInWindow($event, now()->addMinutes(1380), now()->addMinutes(1500))) {
                        $count += $this->queueReminders($event);
                    }
                    $count += $this->inventoryAlert($event);
                }
            });

        return $count;
    }

    private function dispatchOnlineLinks(): int
    {
        $count = 0;
        $notices = app(EventLifecycleNotificationService::class);
        $this->scheduledEvents()->with('information')->whereNotNull('online_join_url')
            ->where(fn ($query) => $query->where('event_type', 'online')->orWhere('is_hybrid', 1))
            ->where(fn ($query) => $query->where('date_type', 'multiple')->orWhere('start_date', '<=', now()->addDay()->toDateString()))
            ->chunkById(100, function ($events) use ($notices, &$count): void {
                foreach ($events as $event) {
                    if (!$this->hasSessionInWindow($event, now()->subMinutes(10), now()->addHour())) {
                        continue;
                    }
                    $this->eligibleBookings($event)->chunkById(100, function ($bookings) use ($event, $notices, &$count): void {
                        foreach ($bookings as $booking) {
                            if ($notices->queueOnlineJoin($event, $booking)?->wasRecentlyCreated) {
                                $count++;
                            }
                        }
                    });
                }
            });

        return $count;
    }

    private function scheduledEvents(): \Illuminate\Database\Eloquent\Builder
    {
        return Event::query()->where('status', 1)
            ->where(fn ($query) => $query->whereNull('lifecycle_status')->orWhere('lifecycle_status', 'scheduled'))
            ->where(fn ($query) => $query->whereNull('end_date_time')->orWhere('end_date_time', '>=', now()->subDay()));
    }

    private function hasSessionInWindow(Event $event, \Carbon\CarbonInterface $from, \Carbon\CarbonInterface $until): bool
    {
        if ($event->date_type !== 'multiple') {
            $start = app(EventLifecycleNotificationService::class)->start($event);

            return $start && $start->betweenIncluded($from, $until);
        }

        $zone = $event->timezone ?: config('app.timezone');

        return $event->dates()->whereBetween('start_date_time', [$from->copy()->timezone($zone), $until->copy()->timezone($zone)])->exists();
    }

    private function dispatchPendingPaymentReminders(): int
    {
        $count = 0;
        PaymentIntent::query()
            ->whereIn('status', ['initialized', 'pending', 'verification_required'])
            ->where('created_at', '<=', now()->subHour())
            ->where(function ($query) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->chunkById(100, function ($intents) use (&$count): void {
                foreach ($intents as $intent) {
                    $payload = (array) ($intent->payload ?: []);
                    $event = Event::with('information')->find($intent->event_id);
                    if (app(MailTemplateService::class)->queueSafely('payment_pending_reminder', $intent->email, [
                        'customer_name' => trim(($payload['fname'] ?? '').' '.($payload['lname'] ?? '')) ?: 'there',
                        'event_title' => $event?->information?->title ?: 'your event',
                        'amount' => strtoupper((string) $intent->currency).' '.number_format((float) $intent->amount, 2),
                        'reference' => $intent->reference,
                        'hold_expires_at' => $intent->expires_at?->format('D, j M Y · g:i A'),
                        'checkout_link' => $intent->recoveryUrl(),
                    ], $intent, 'pending-reminder:'.$intent->reference)) $count++;
                }
            });
        return $count;
    }

    private function eligibleBookings(Event $event): \Illuminate\Database\Eloquent\Builder
    {
        return Booking::query()->where('event_id', $event->id)
            ->whereIn('paymentStatus', ['paid', 'completed', 'free', '1'])
            ->where(fn ($query) => $query->whereNull('refund_status')->orWhere('refund_status', '!=', 'refunded'));
    }

    private function queueReminders(Event $event): int
    {
        $queued = 0;
        $notices = app(EventLifecycleNotificationService::class);
        $from = now()->addMinutes(1380);
        $until = now()->addMinutes(1500);

        $this->eligibleBookings($event)->chunkById(100, function ($bookings) use ($event, $notices, $from, $until, &$queued): void {
            foreach ($bookings as $booking) {
                $start = $notices->startForBooking($event, $booking);
                if (!$start || !$start->betweenIncluded($from, $until)) {
                    continue;
                }
                $ticketsUrl = $booking->customer_id
                    ? route('customer.booking_details', ['id' => $booking->id])
                    : app(BookingCompletionUrlService::class)->make((int) $event->id, (int) $booking->id, expiresAt: $start->copy()->addDay());

                $delivery = app(LifecycleMailService::class)->queueSafely(LifecycleMailCatalog::BUYER_EVENT_REMINDER, $booking->email, [
                    'event_title' => $event->information?->title ?: 'Your event',
                    'event_image' => \App\Support\PublicImage::flyer($event->thumbnail),
                    'event_date' => $start->format('D, j M Y · g:i A'),
                    'event_venue' => $this->venue($event),
                    'tickets_url' => $ticketsUrl,
                    'customer_name' => trim((string) $booking->fname.' '.(string) $booking->lname) ?: 'there',
                ], $booking, [], '24h:'.$start->toIso8601String());
                if ($delivery?->wasRecentlyCreated) {
                    $queued++;
                }
            }
        });

        return $queued;
    }

    private function inventoryAlert(Event $event): int
    {
        if (!$event->organizer) return 0;

        $options = $event->tickets->flatMap(fn ($ticket) => $ticket->pricing_type === 'variation'
            ? (json_decode((string) $ticket->variations, true) ?: [])
            : [['ticket_available_type' => $ticket->ticket_available_type, 'ticket_available' => $ticket->ticket_available]]);
        if ($options->isEmpty() || $options->contains(fn ($option) => ($option['ticket_available_type'] ?? null) !== 'limited')) {
            return 0;
        }

        // Checkout and reservation processing already decrement available stock.
        $remaining = $options->sum(fn ($option) => max(0, (int) ($option['ticket_available'] ?? 0)));
        $remaining += (int) TicketReservation::query()->where('event_id', $event->id)
            ->where('status', 'active')->sum('quantity');
        $sold = 0;
        $gross = 0.0;
        foreach ($this->eligibleBookings($event)->select(['quantity', 'variation', 'price', 'tax'])->cursor() as $booking) {
            $selections = json_decode((string) $booking->variation, true);
            $sold += is_array($selections) && $selections !== []
                ? array_sum(array_column($selections, 'qty'))
                : (int) $booking->quantity;
            $gross += (float) $booking->price + (float) $booking->tax;
        }
        if ($remaining > max(5, (int) ceil(($sold + $remaining) * .1))) return 0;
        $soldOut = $remaining === 0;
        $delivery = app(LifecycleMailService::class)->queueSafely(
            LifecycleMailCatalog::ORGANIZER_INVENTORY_ALERT,
            $event->organizer->email,
            [
                'event_name' => $event->information->title ?? 'Your event',
                'event_image' => \App\Support\PublicImage::flyer($event->thumbnail),
                'event_date' => app(EventLifecycleNotificationService::class)->start($event)?->format('D, j M Y · g:i A'),
                'event_venue' => $this->venue($event),
                'organizer_name' => $event->organizer->username ?: 'there',
                'sold_out' => $soldOut,
                'tickets_sold' => $sold,
                'ticket_quantity' => $sold,
                'amount' => ($event->currency ?: 'NGN').' '.number_format($gross, 2),
                'tickets_remaining' => $remaining,
                'tickets_manage_url' => url('/dashboard/tickets'),
            ],
            $event,
            [],
            $soldOut ? 'sold-out' : 'selling-fast'
        );

        return $delivery?->wasRecentlyCreated ? 1 : 0;
    }

    private function dispatchSummaries(string $mode): int
    {
        $from = $mode === 'weekly' ? now()->subWeek() : now()->subDay();
        $periodKey = $mode . ':' . ($mode === 'weekly' ? now()->format('o-W') : now()->toDateString());
        $count = 0;
        Organizer::query()->where('status', 1)->whereNotNull('email')->chunkById(100, function ($organizers) use ($from, $periodKey, $mode, &$count): void {
            foreach ($organizers as $organizer) {
                // One preference controls both scheduled digests. Keeping the
                // daily and weekly sends behind the same opt-in prevents a
                // disabled setting from continuing to generate weekly mail.
                if (!$organizer->preferenceEnabled('daily_summary', true)) {
                    continue;
                }
                $sales = Booking::query()->where('organizer_id', $organizer->id)
                    ->whereIn('paymentStatus', ['completed', 'free', '1'])->where('created_at', '>=', $from);
                $orders = (clone $sales)->count();
                $tickets = (int) (clone $sales)->sum('quantity');
                $gross = (float) (clone $sales)->sum(DB::raw('price + tax'));
                $refunds = (float) Booking::where('organizer_id', $organizer->id)->where('updated_at', '>=', $from)->sum('refunded_amount');
                if (app(LifecycleMailService::class)->queueSafely(
                    LifecycleMailCatalog::ORGANIZER_SALES_SUMMARY,
                    $organizer->email,
                    [
                        'period_label' => ucfirst($mode),
                        'summary' => $orders ? 'Your events kept moving. Here is the latest performance.' : 'No new orders arrived in this period. Your dashboard is ready when you want to promote an event.',
                        'gross_amount' => 'NGN ' . number_format($gross, 2),
                        'ticket_count' => $tickets,
                        'order_count' => $orders,
                        'refund_amount' => 'NGN ' . number_format($refunds, 2),
                        'analytics_url' => route('organizer.dashboard'),
                    ],
                    $organizer,
                    [],
                    $periodKey
                )) $count++;
            }
        });
        return $count;
    }

    private function venue(Event $event): string
    {
        $parts = array_filter([
            $event->information->address ?? null,
            $event->information->city ?? null,
            $event->information->state ?? null,
        ]);
        return $parts ? implode(', ', $parts) : ($event->event_type === 'online' ? 'Online' : 'See event page');
    }
}
