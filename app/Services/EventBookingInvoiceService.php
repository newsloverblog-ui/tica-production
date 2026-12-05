<?php

namespace App\Services;

use App\Models\Event\Booking;
use App\Models\Event\EventContent;
use App\Models\Language;
use Dompdf\Frame;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Session;
use PDF;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class EventBookingInvoiceService
{
    public function __construct(
        private readonly TicketDocumentService $tickets,
        private readonly EventBookingDocumentStorage $documents,
    ) {
    }

    public function generate(Booking $booking): string
    {
        return $this->documents->storeInvoice($booking, $this->renderInvoice($booking));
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
        $html = view('frontend.event.tickets-pdf', compact('booking', 'ticketUnits', 'event'))->render();
        $makeDocument = static function (float $height) use ($html) {
            $document = PDF::loadHTML($html)->setPaper([0, 0, 764, $height]);
            $document->getDomPDF()->setHttpContext(stream_context_create(['http' => ['timeout' => 3]]));

            return $document;
        };

        // Measure the rendered ticket so long names, venues and seating details
        // can wrap without being cut off by a fixed-height PDF page.
        $layout = $makeDocument(596);
        $ticketBottom = 0;
        $layout->getDomPDF()->setCallbacks([[
            'event' => 'end_frame',
            'f' => static function (Frame $frame) use (&$ticketBottom): void {
                $node = $frame->get_node();
                if ($node instanceof \DOMElement && $node->getAttribute('class') === 'admission-ticket') {
                    [, $top, , $height] = $frame->get_border_box();
                    $ticketBottom = max($ticketBottom, $top + $height);
                }
            },
        ]]);
        $layout->render();
        $height = ceil($ticketBottom) + 3;
        if ($height >= 596 || $ticketBottom <= 0 || $layout->getDomPDF()->getCanvas()->get_page_count() !== $ticketUnits->count()) {
            return $layout->output();
        }

        $document = $makeDocument($height);
        $document->render();

        return $document->getDomPDF()->getCanvas()->get_page_count() === $ticketUnits->count()
            ? $document->output()
            : $layout->output();
    }

    public function ticketFilename(Booking $booking, ?int $sequence = null): string
    {
        $reference = preg_replace('/[^a-zA-Z0-9_-]/', '-', $booking->order_reference);

        return $reference . ($sequence === null ? '-tickets.pdf' : '-ticket-' . $sequence . '.pdf');
    }

    public function receiptFilename(Booking $booking): string
    {
        return preg_replace('/[^a-zA-Z0-9_-]/', '-', $booking->order_reference) . '-receipt.pdf';
    }

    public function download(string $pdf, string $filename): Response
    {
        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Ensure the booking has a readable private invoice.
     *
     * Fulfilment normally creates the invoice asynchronously. Rebuilding a
     * missing document here keeps authorized invoice links useful while the
     * queue is still catching up, and also repairs legacy records whose file
     * reference no longer resolves.
     */
    public function ensureAvailable(Booking $booking): string
    {
        if ((string) $booking->invoice !== '') {
            try {
                $this->documents->invoiceAttachmentPath($booking);

                return (string) $booking->invoice;
            } catch (RuntimeException) {
                // Rebuild the organizer-owned document below.
            }
        }

        $path = $this->generate($booking);
        $booking->forceFill(['invoice' => $path])->save();

        return $path;
    }

    public function renderInvoice(Booking $bookingInfo): string
    {
        $language = $this->language();
        $eventInfo = EventContent::query()
            ->where('event_id', $bookingInfo->event_id)
            ->where('language_id', $language->id)
            ->first();

        $document = PDF::loadView('frontend.event.invoice', compact('bookingInfo', 'eventInfo'));
        $document->getDomPDF()->setHttpContext(stream_context_create(['http' => ['timeout' => 3]]));

        return $document->output();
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
