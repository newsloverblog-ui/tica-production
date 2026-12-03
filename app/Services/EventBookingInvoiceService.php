<?php

namespace App\Services;

use App\Models\Event\Booking;
use App\Models\Event\EventContent;
use App\Models\Language;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Session;
use PDF;
use RuntimeException;

class EventBookingInvoiceService
{
    public function __construct(
        private readonly TicketDocumentService $tickets,
        private readonly EventBookingDocumentStorage $documents,
    ) {
    }

    /**
     * Build a private PDF from the booking's current ticket state.
     *
     * When $bookingRecipientOnly is true, accepted transfers are omitted and
     * inactive ticket units are rendered without reusable admission QR codes.
     */
    public function generate(Booking $booking, bool $bookingRecipientOnly = false): string
    {
        return $this->renderAndStore($booking, $bookingRecipientOnly);
    }

    public function generateCurrentTickets(Booking $booking): string
    {
        return $this->documents->storeCurrentTickets($booking, $this->renderCurrentTickets($booking));
    }

    public function renderCurrentTickets(Booking $booking, ?int $sequence = null): string
    {
        $ticketUnits = $this->tickets->generateQrCodes($booking, true)
            ->filter(fn ($ticket) => $ticket->qr_data_uri && ($sequence === null || (int) $ticket->sequence === $sequence))
            ->values();

        return $this->renderTicketUnits($booking, $ticketUnits);
    }

    public function renderTicketUnits(Booking $booking, Collection $ticketUnits): string
    {
        if ($ticketUnits->isEmpty()) {
            throw new \DomainException('This booking has no active tickets available for download.');
        }

        $event = $this->tickets->eventDetails($booking, pdf: true);
        $document = PDF::loadView('frontend.event.tickets-pdf', compact('booking', 'ticketUnits', 'event'))
            ->setPaper('a4', 'landscape');
        $document->getDomPDF()->setHttpContext(stream_context_create(['http' => ['timeout' => 3]]));

        return $document->output();
    }

    public function ticketFilename(Booking $booking, ?int $sequence = null): string
    {
        $reference = preg_replace('/[^a-zA-Z0-9_-]/', '-', $booking->order_reference);

        return $reference . ($sequence === null ? '-tickets.pdf' : '-ticket-' . $sequence . '.pdf');
    }

    /**
     * Ensure the booking has a readable private invoice.
     *
     * Fulfilment normally creates the invoice asynchronously. Rebuilding a
     * missing document here keeps authorized invoice links useful while the
     * queue is still catching up, and also repairs legacy records whose file
     * reference no longer resolves.
     */
    public function ensureAvailable(Booking $booking, bool $bookingRecipientOnly = false): string
    {
        if ((string) $booking->invoice !== '') {
            try {
                $this->documents->invoiceAttachmentPath($booking);

                return (string) $booking->invoice;
            } catch (RuntimeException) {
                // Rebuild the organizer-owned document below.
            }
        }

        $path = $this->generate($booking, $bookingRecipientOnly);
        $booking->forceFill(['invoice' => $path])->save();

        return $path;
    }

    private function renderAndStore(Booking $booking, bool $bookingRecipientOnly): string
    {
        $this->tickets->generateQrCodes($booking, $bookingRecipientOnly);

        $language = $this->language();
        $eventInfo = EventContent::query()
            ->where('event_id', $booking->event_id)
            ->where('language_id', $language->id)
            ->first();

        $bookingInfo = $booking;
        $width = '50%';
        $float = 'right';
        $mb = '35px';
        $ml = '18px';

        $document = PDF::loadView(
            'frontend.event.invoice',
            compact('bookingInfo', 'eventInfo', 'width', 'float', 'mb', 'ml')
        );
        $document->getDomPDF()->setHttpContext(stream_context_create(['http' => ['timeout' => 3]]));
        return $this->documents->storeInvoice($booking, $document->output());
    }

    private function language(): Language
    {
        $locale = Session::get('lang');
        $language = $locale
            ? Language::query()->where('code', $locale)->first()
            : null;

        $language ??= Language::query()->where('is_default', 1)->first();

        if (!$language) {
            throw new RuntimeException('A default language is required to generate ticket documents.');
        }

        return $language;
    }
}
