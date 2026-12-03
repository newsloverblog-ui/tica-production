<?php

namespace App\Services;

use App\Models\Event\Booking;
use DateTimeInterface;
use Illuminate\Support\Facades\URL;

final class BookingCompletionUrlService
{
    public function booking(int $eventId, int $bookingId): Booking
    {
        return Booking::query()
            ->whereKey($bookingId)
            ->where('event_id', $eventId)
            ->firstOrFail();
    }

    public function make(int $eventId, int $bookingId, ?string $via = null, ?DateTimeInterface $expiresAt = null): string
    {
        $parameters = [
            'id' => $eventId,
            'booking_id' => $bookingId,
        ];

        if ($via !== null && $via !== '') {
            $parameters['via'] = $via;
        }

        // Sign the path rather than the deployment host. TICA runs behind Vercel's
        // proxy, where the public scheme/host can differ from Laravel's request
        // context during the Paystack return. The route remains tamper-evident,
        // while the resulting link can safely survive that proxy boundary.
        $relativeUrl = URL::temporarySignedRoute(
            'event_booking.complete',
            $expiresAt ?? now()->addHours(24),
            $parameters,
            false
        );

        return URL::to($relativeUrl);
    }

    public function tickets(Booking $booking, ?int $sequence = null): string
    {
        $parameters = ['id' => $booking->event_id, 'booking_id' => $booking->id];
        if ($sequence !== null) {
            $parameters['sequence'] = $sequence;
        }

        return URL::temporarySignedRoute('event_booking.tickets', now()->addHours(24), $parameters, false);
    }
}
