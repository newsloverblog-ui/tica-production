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

<p style="margin:0 0 14px">{{ $message['intro'] }}</p>
@include('emails.partials.event-panel', [
  'event' => $message['event'], 'count' => isset($details['Tickets']) ? $details['Tickets'].' '.((int) $details['Tickets'] === 1 ? 'ticket' : 'tickets') : null,
  'caption' => null, 'reference' => $details['Order'] ?? null, 'description' => $admission,
])
@if($message['primary_action'])
  @include('emails.partials.action', ['action' => $message['primary_action']])
@endif
<p style="margin:0 0 14px">Have your QR code ready at entry.</p>
@include('emails.partials.details', ['detailsTitle' => 'Order summary', 'details' => $receipt])
@if($calendar)
  <p style="margin:0 0 14px"><a href="{{ $calendar['url'] }}" style="color:#1D4ED8;text-decoration:underline">{{ $calendar['label'] }}</a></p>
@endif
