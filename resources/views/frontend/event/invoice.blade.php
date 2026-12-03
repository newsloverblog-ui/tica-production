<!DOCTYPE html>
<html lang="{{ $currentLanguageInfo->code }}" @if ($currentLanguageInfo->direction == 1) dir="rtl" @endif>

<head>
  {{-- required meta tags --}}
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta http-equiv="X-UA-Compatible" content="ie=edge">

  {{-- title --}}
  <title>{{ 'Invoice | ' . config('app.name') }}</title>

  @php
    $invoiceAsset = static function (string $path, ?string $url = null): string {
      $local = public_path($path);
      return is_file($local) ? $local : ($url ?? asset($path));
    };
    $brandFile = basename((string) $websiteInfo->logo);
    $brandUrl = \App\Support\PublicImage::url('assets/admin/img', $brandFile);
    $invoiceLogo = $brandUrl
      ? $invoiceAsset('assets/admin/img/' . $brandFile, $brandUrl)
      : $invoiceAsset('assets/tica-ui/img/tica-logo.png');
  @endphp
  <style>
    @include('frontend.documents.fonts')
    @page { margin: 17mm; }
    body { margin: 0; font-size: 10.5pt; }
    .receipt-header { margin-bottom: 22pt; padding-bottom: 14pt; border-bottom: 2pt solid #2f5bd8; }
    .receipt-logo { width: 105pt; max-height: 48pt; margin-bottom: 12pt; }
    h1, h2, p { margin: 0; }
    h1 { font-size: 24pt; line-height: 1.2; }
    h2 { font-size: 13pt; line-height: 1.3; margin-bottom: 9pt; }
    .muted { color: #4e5e75; }
    .receipt-reference { color: #4e5e75; margin-top: 5pt; }
    .receipt-pay { background: #f1f5ff; border: 1px solid #d3dff5; border-radius: 8pt; padding: 12pt 14pt; margin-bottom: 18pt; }
    .receipt-pay strong { font-size: 18pt; }
    .receipt-columns { width: 100%; border-collapse: collapse; margin-bottom: 16pt; table-layout: fixed; }
    .receipt-columns td { width: 50%; vertical-align: top; padding: 0 12pt 0 0; }
    .receipt-rows { width: 100%; margin: 0; border-collapse: collapse; table-layout: fixed; }
    .receipt-rows th, .receipt-rows td { padding: 3pt 6pt 3pt 0; vertical-align: top; }
    .receipt-rows th { width: 39%; color: #4e5e75; font-size: 9pt; font-weight: 400; text-align: left; }
    .receipt-rows td { width: 61%; overflow-wrap: break-word; }
    .receipt-lines { width: 100%; border-collapse: collapse; margin: 8pt 0 14pt; }
    .receipt-lines th { text-align: start; background: #eef3fc; }
    .receipt-lines th, .receipt-lines td { border-bottom: 1px solid #dce4ef; padding: 7pt; }
    .receipt-lines td + td, .receipt-lines th + th { text-align: end; }
    .receipt-appendix { page-break-before: always; }
    .tica-ticket { border: 1px solid #dce4ef; border-radius: 9pt; padding: 14pt; margin: 12pt 0; text-align: center; page-break-inside: avoid; }
    .tica-ticket p { margin-bottom: 4pt; }
    .tica-ticket__event { font-size: 15pt; }
    .tica-ticket__number { font-size: 13pt; color: #2f5bd8; }
    .tica-ticket__logo { width: 36pt; height: 36pt; margin-bottom: 6pt; }
    .tica-ticket__meta { color: #4e5e75; font-size: 9pt; }
    .tica-ticket__id { color: #4e5e75; font-size: 8pt; overflow-wrap: break-word; }
  </style>
</head>
<body>
  @php
    $event = $bookingInfo->evnt;
    $amount = static function ($value) use ($bookingInfo) {
        $symbol = $bookingInfo->currencySymbol;
        $code = $bookingInfo->currencyText ?: $bookingInfo->evnt?->currency;
        $position = $symbol ? $bookingInfo->currencySymbolPosition : $bookingInfo->currencyTextPosition;
        $currency = $symbol ?: $code;
        $separator = $symbol ? '' : ' ';
        $formatted = number_format((float) $value, 2);
        return trim($position === 'right' ? $formatted . $separator . $currency : $currency . $separator . $formatted);
    };
    $start = $bookingInfo->event_date ? rescue(fn () => \Carbon\Carbon::parse($bookingInfo->event_date), null, false) : null;
    $schedule = $event?->date_type === 'single' ? $event : null;
    if (!$schedule && $event && $start) {
        $schedule = $event->dates()->whereDate('start_date', $start)->where('start_time', $start->format('H:i'))->first();
    }
    $end = $schedule?->end_date ? rescue(fn () => \Carbon\Carbon::parse($schedule->end_date.' '.$schedule->end_time), null, false) : null;
    $status = match ((string) $bookingInfo->paymentStatus) {
        'completed', '1' => __('Completed'),
        'free' => __('Free'),
        'pending' => __('Pending'),
        'rejected' => __('Rejected'),
        default => '—',
    };
    $ticketUnits = $bookingInfo->ticketUnits;
    $variations = json_decode((string) $bookingInfo->variation, true);
    $variations = is_array($variations) ? array_filter($variations, 'is_array') : [];
    $bookingRows = [
        __('Event name') => $eventInfo?->title,
        __('Event starts') => $start?->translatedFormat('j M Y · g:i A'),
        __('Event ends') => $end?->translatedFormat('j M Y · g:i A'),
        __('Duration') => $schedule?->duration,
        __('Quantity') => $bookingInfo->quantity,
        __('Booking ID') => $bookingInfo->booking_id,
    ];
    $billingRows = [
        __('Name') => trim($bookingInfo->fname . ' ' . $bookingInfo->lname),
        __('Email') => $bookingInfo->email,
        __('Contact number') => $bookingInfo->phone,
        __('Payment method') => $bookingInfo->paymentMethod,
        __('Payment status') => $status,
    ];
  @endphp

  <header class="receipt-header">
    <img class="receipt-logo" src="{{ $invoiceLogo }}" alt="TICA">
    <h1>{{ __('Booking invoice') }}</h1>
    <p class="receipt-reference">{{ $bookingInfo->order_reference }} · {{ $bookingInfo->created_at?->translatedFormat('j M Y') }}</p>
  </header>
  <div class="receipt-pay">
    <p>{{ in_array((string) $bookingInfo->paymentStatus, ['completed', '1', 'free'], true) ? __('Total paid') : __('Order total') }}</p>
    <strong>{{ $amount($bookingInfo->price + $bookingInfo->tax) }}</strong>
  </div>

  <table class="receipt-columns" role="presentation">
    <tr>
      <td>
        <h2>{{ __('Booking details') }}</h2>
        <table class="receipt-rows" aria-label="{{ __('Booking details') }}"><tbody>
          @foreach ($bookingRows as $label => $value)
            @if (filled($value))<tr><th scope="row">{{ $label }}</th><td>{{ $value }}</td></tr>@endif
          @endforeach
        </tbody></table>
      </td>
      <td>
        <h2>{{ __('Billing details') }}</h2>
        <table class="receipt-rows" aria-label="{{ __('Billing details') }}"><tbody>
          @foreach ($billingRows as $label => $value)
            @if (filled($value))<tr><th scope="row">{{ $label }}</th><td>{{ $value }}</td></tr>@endif
          @endforeach
        </tbody></table>
      </td>
    </tr>
  </table>

  @if ($variations)
    <h2>{{ __('Tickets ordered') }}</h2>
    <table class="receipt-lines">
      <thead><tr><th scope="col">{{ __('Ticket') }}</th><th scope="col">{{ __('Quantity') }}</th></tr></thead>
      <tbody>
        @foreach ($variations as $variation)
          @php
            $ticketName = $variation['name'] ?? null;
            if (!$ticketName && !empty($variation['ticket_id'])) {
                $ticketName = \App\Models\Event\TicketContent::where('ticket_id', $variation['ticket_id'])
                    ->where('language_id', $currentLanguageInfo->id)->value('title');
            }
          @endphp
          <tr><td>{{ $ticketName ?: __('Ticket') }}</td><td>{{ $variation['qty'] ?? '—' }}</td></tr>
        @endforeach
      </tbody>
    </table>
  @endif

  <h2>{{ __('Payment breakdown') }}</h2>
  <table class="receipt-lines">
    <tbody>
      <tr><td>{{ __('Early bird discount') }}</td><td>{{ $amount($bookingInfo->early_bird_discount) }}</td></tr>
      <tr><td>{{ __('Coupon discount') }}</td><td>{{ $amount($bookingInfo->discount) }}</td></tr>
      <tr><td>{{ __('Booking fee') }}</td><td>{{ $amount($bookingInfo->tax) }}</td></tr>
    </tbody>
  </table>

  @foreach ($ticketUnits->chunk(2) as $pageTickets)
    <section class="receipt-appendix">
      <h2>{{ __('Admission tickets') }}</h2>
      <p class="muted">{{ $bookingInfo->order_reference }}</p>
      @foreach ($pageTickets as $ticketUnit)
        @php
          $design = (array) optional($ticketUnit->ticket)->design_settings;
          $show = static fn ($field) => !array_key_exists('show_'.$field, $design) || filter_var($design['show_'.$field], FILTER_VALIDATE_BOOLEAN);
          $accent = preg_match('/\A#[0-9A-Fa-f]{6}\z/', (string) ($design['accent'] ?? '')) ? $design['accent'] : '#2f5bd8';
          $category = $ticketUnit->variation_name ?: optional($ticketUnit->ticket)->title;
          $venue = collect([optional($eventInfo)->address, optional($eventInfo)->city])->filter()->join(', ');
          $eventLogoName = basename((string) optional($eventInfo)->thumbnail);
          $eventLogoUrl = \App\Support\PublicImage::flyer($eventLogoName);
          $eventLogo = $eventLogoUrl ? $invoiceAsset('assets/admin/img/event/thumbnail/' . $eventLogoName, $eventLogoUrl) : null;
        @endphp
        <div class="tica-ticket" style="border-top: 3pt solid {{ $accent }};">
          @if ($show('logo') && $eventLogo)
            <img class="tica-ticket__logo" src="{{ $eventLogo }}" alt="{{ __('Event logo') }}">
          @endif
          <p class="tica-ticket__event"><strong>{{ @$eventInfo->title }}</strong></p>
          @if ($show('number'))
            <p class="tica-ticket__number"><strong>{{ $ticketUnit->ticket_number ?: __('Ticket').' '.$ticketUnit->sequence.' '.__('of').' '.$ticketUnits->count() }}</strong></p>
          @endif
          @if ($show('attendee') && $ticketUnit->holder_name)
            <p class="tica-ticket__meta">{{ $ticketUnit->holder_name }}</p>
          @endif
          @if ($show('category') && $category)
            <p class="tica-ticket__meta">{{ $category }}</p>
          @endif
          @if ($show('date'))
            <p class="tica-ticket__meta">{{ FullDateTimeInvoice($bookingInfo->event_date) }}</p>
          @endif
          @if ($show('venue') && $venue)
            <p class="tica-ticket__meta">{{ $venue }}</p>
          @endif
          @php
            $seatParts = collect([
              $show('section') ? $ticketUnit->assignedSectionName() : null,
              $show('row') && $ticketUnit->row_label ? __('Row').' '.$ticketUnit->row_label : null,
              $show('seat') && $ticketUnit->seat_label ? __('Seat').' '.$ticketUnit->seat_label : null,
            ])->filter();
          @endphp
          @if ($seatParts->isNotEmpty())<p class="tica-ticket__meta">{{ $seatParts->join(' · ') }}</p>@endif
          @if ($ticketUnit->status === 'issued' && $ticketUnit->qr_data_uri)
            <img style="width: 105pt; height: 105pt;"
              src="{{ $ticketUnit->qr_data_uri }}"
              alt="{{ __('Ticket QR code') }}">
          @else
            <p><strong>{{ __(ucfirst(str_replace('_', ' ', $ticketUnit->status))) }}</strong></p>
            <p class="muted" style="font-size: 10px;">{{ __('This admission credential is no longer active and its QR code is intentionally omitted.') }}</p>
          @endif
          @if ($show('status'))<p class="tica-ticket__meta">{{ __('Status') }}: {{ __(ucfirst(str_replace('_', ' ', $ticketUnit->status))) }}</p>@endif
          <p class="tica-ticket__id">{{ __('Secure ticket ID') }}: {{ $ticketUnit->public_id }}</p>
        </div>
      @endforeach
    </section>
  @endforeach
</body>
</html>
