<?php

namespace App\Services;

use App\Models\BookingDelivery;
use App\Models\Event\Booking;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class BookingTicketRecipientMailService
{
    public function __construct(
        private readonly ConfiguredMailer $mailer,
        private readonly EventBookingInvoiceService $documents,
    ) {
    }

    public function send(Booking $booking, Collection $units, string $eventTitle): void
    {
        foreach ($units->filter(fn ($unit) => $unit->qr_data_uri) as $unit) {
            Cache::lock('booking-ticket-email:'.$unit->id, 300)->block(10, function () use ($booking, $unit, $eventTitle) {
                $delivery = BookingDelivery::firstOrCreate([
                    'booking_id' => $booking->id,
                    'kind' => 'ticket_recipient_'.$unit->id,
                ], ['status' => 'pending']);
                if ($delivery->status === 'sent') {
                    return;
                }

                $name = e($unit->holder_name ?: __('there'));
                $event = e($eventTitle);
                $filename = $this->documents->ticketFilename($booking, (int) $unit->sequence);
                $this->mailer->sendHtml(
                    $unit->holder_email,
                    'Your ticket for '.$eventTitle,
                    "<p>Hi {$name},</p><p>Your ticket for {$event} is attached. Have its QR code ready at entry.</p>",
                    pdfAttachments: [$filename => $this->documents->renderTicketUnits($booking, collect([$unit]))],
                );
                $delivery->forceFill(['status' => 'sent', 'sent_at' => now()])->save();
            });
        }
    }
}
