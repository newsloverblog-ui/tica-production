@php
  $details = $message['details'];
  $ticketLabels = array_unique(array_filter(array_column($message['tickets'], 'label')));
  $admission = count($ticketLabels) === 1 && count($message['tickets']) === (int) ($details['Tickets'] ?? 0)
    ? reset($ticketLabels) : null;
  $calendar = $message['secondary_action'];
  $receipt = [];
  if (isset($details['Subtotal'])) {
    $quantity = $details['Tickets'] ?? null;
    $line = $quantity ? $quantity.' × '.($admission ?? ($quantity == 1 ? 'ticket' : 'tickets')) : 'Ticket subtotal';
    $receipt[$line] = $details['Subtotal'];
  }
  foreach (['Booking fee', 'Total paid'] as $label) {
    if (isset($details[$label])) $receipt[$label] = $details[$label];
  }
@endphp

<p style="margin:0 0 26px">{{ $message['intro'] }}</p>
@include('emails.partials.event-panel', [
  'event' => $message['event'], 'tone' => 'info', 'count' => $details['Tickets'] ?? null,
  'caption' => 'Booking approved', 'reference' => $details['Order'] ?? null, 'description' => $admission,
])
@if($message['primary_action'])
  @include('emails.partials.action', ['action' => $message['primary_action']])
@endif
<p style="margin:0 0 16px;font-size:12px;text-align:center">Have your QR code ready at entry.</p>
@include('emails.partials.details', ['detailsTitle' => 'Order summary', 'details' => $receipt])
@if($calendar)
  <p style="margin:12px 0 0;color:#526079;font-size:12px">
    <a href="{{ $calendar['url'] }}" style="color:{{ $confirmationColor }};font-weight:600;text-decoration:underline">{{ $calendar['label'] }}</a>
  </p>
@endif
