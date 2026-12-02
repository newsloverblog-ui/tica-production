<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
  <meta charset="utf-8">
  <title>{{ __('Event tickets') }}</title>
  <style>
    @page { margin: 28mm 14mm; }
    body { margin: 0; font-family: 'DejaVu Sans', sans-serif; color: #102648; }
    .admission-ticket { page-break-inside: avoid; }
    .admission-ticket + .admission-ticket { page-break-before: always; }
    .admission-ticket__layout { width: 100%; table-layout: fixed; border-collapse: separate; border-spacing: 0; }
    .admission-ticket__layout td { height: 239pt; }
    .admission-ticket__event { padding: 0; width: 38%; vertical-align: middle; background: #f9faff; border-radius: 13pt 0 0 13pt; }
    .admission-ticket__event--full { width: 78%; }
    .admission-ticket__artwork { background: #101b30 center / contain no-repeat; }
    .admission-ticket__poster { padding: 18pt 19pt; }
    .admission-ticket__event h2 { margin: 5pt 0 12pt; font-size: 31pt; line-height: 1.04; overflow-wrap: break-word; }
    .admission-ticket__type, .admission-ticket__label { font-size: 8pt; text-transform: uppercase; letter-spacing: 1.4pt; font-weight: bold; }
    .admission-ticket__type { color: #2c55d3; }
    .admission-ticket__label { font-size: 11pt; }
    .admission-ticket__group { color: #465065; font-size: 8pt; font-weight: bold; }
    .admission-ticket__date { border-top: 1pt solid #dbe1eb; padding-top: 8pt; font-size: 11pt; font-weight: bold; }
    .admission-ticket__venue { color: #465065; font-size: 9pt; }
    .admission-ticket__stub { vertical-align: middle; background: #f7f3ed; border-left: 2pt dashed #978d82; border-radius: 0 13pt 13pt 0; padding: 12pt; width: 22%; text-align: center; overflow-wrap: break-word; }
    .admission-ticket__scan { margin-top: 10pt; }
    .admission-ticket__qr { padding: 6pt; background: #fff; width: 105pt; height: 105pt; }
    .admission-ticket__hint, .admission-ticket__holder { color: #465065; font-size: 8pt; }
    .admission-ticket__details { margin: 7pt 0 0; padding-top: 5pt; border-top: 1pt solid #dcd3c7; }
    .admission-ticket__detail { display: inline-block; width: 45%; vertical-align: top; margin-bottom: 4pt; }
    .admission-ticket__detail--wide { display: block; width: 100%; }
    .admission-ticket__detail dt { color: #465065; font-size: 7pt; }
    .admission-ticket__detail dd { margin: 0; font-size: 9pt; font-weight: bold; }
    .admission-ticket p { margin: 0 0 4pt; }
  </style>
</head>
<body>
  @foreach ($ticketUnits as $ticket)
    @include('frontend.event.partials.admission-ticket', ['ticket' => $ticket])
  @endforeach
</body>
</html>
