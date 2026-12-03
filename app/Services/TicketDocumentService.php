<?php

namespace App\Services;

use App\Models\Event\Booking;
use App\Models\Event\EventCategory;
use App\Models\Language;
use App\Support\PublicImage;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class TicketDocumentService
{
    public function eventDetails(Booking $booking, bool $pdf = false): array
    {
        $event = $booking->evnt;
        $languageId = Language::query()->where('code', session('lang', app()->getLocale()))->value('id');
        $information = $event?->information()
            ->orderByRaw('CASE WHEN language_id = ? THEN 0 ELSE 1 END', [$languageId ?? 0])
            ->first() ?? $booking->event;
        $filename = basename((string) $event?->thumbnail);
        $artwork = PublicImage::flyer($filename);
        $localArtwork = public_path('assets/admin/img/event/thumbnail/' . $filename);
        $startsAt = strtotime((string) $booking->event_date);

        return [
            'title' => $information?->title ?: __('Event ticket'),
            'category' => $information?->event_category_id
                ? EventCategory::query()->whereKey($information->event_category_id)->value('name')
                : null,
            'date' => $startsAt === false ? null : date('D, j M Y', $startsAt),
            'time' => $startsAt === false ? null : date('g:i A', $startsAt),
            'venue' => $event?->event_type === 'online'
                ? __('Online event')
                : collect([$information?->address, $information?->city])->filter()->unique()->join(', '),
            'artwork' => $pdf && $artwork && is_file($localArtwork) ? $localArtwork : $artwork,
        ];
    }

    public function generateQrCodes(Booking $booking, bool $bookingRecipientOnly = false): Collection
    {
        $issued = app(TicketIssuanceService::class)->issueForBooking($booking);
        $units = new EloquentCollection($issued->all());

        if ($bookingRecipientOnly) {
            // Accepted transfers belong to the recipient. A resend to the
            // original booking address must not disclose the recipient's live QR.
            $units = $units->filter(function ($unit) use ($booking) {
                return $unit->holder_customer_id === null
                    || ($booking->customer_id && (int) $unit->holder_customer_id === (int) $booking->customer_id);
            })->values();
        }

        $this->prepareUnits($booking, $units);
        $booking->setRelation('ticketUnits', $units);

        return $units;
    }

    public function prepareUnits(Booking $booking, EloquentCollection $units, bool $allowQr = true): void
    {
        $units->loadMissing('ticket');
        $units->filter(fn ($unit) => $unit->seat_id && blank($unit->section_label))->loadMissing('seat.section');
        $selections = json_decode((string) $booking->variation, true);
        $selectedTiers = array_fill_keys(array_column(is_array($selections) ? $selections : [], 'ticket_id'), true);

        foreach ($units as $unit) {
            // Group products are fulfilled as one independently scannable pass per person.
            $tier = $unit->ticket;
            $unit->setAttribute('admission_group_size', $tier && $tier->event_type !== 'online' && isset($selectedTiers[$tier->id])
                ? $tier->admitsPerTicket()
                : 1);
            if ($allowQr && $unit->status === 'issued') {
                $svg = QrCode::format('svg')->size(240)->margin(2)->generate(
                    signedTicketUnitPayload($unit->public_id, $unit->event_id)
                );
                // Keep the signed admission payload in-memory while rendering the
                // private invoice. Never leave reusable QR files in the public root.
                $unit->setAttribute('qr_data_uri', 'data:image/svg+xml;base64,'.base64_encode((string) $svg));
            } else {
                // A resent document must never reproduce a checked-in, revoked,
                // refunded or otherwise inactive admission credential.
                $unit->setAttribute('qr_data_uri', null);
            }
        }
    }
}
