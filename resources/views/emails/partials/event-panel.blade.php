@php
  $when = array_filter([$event['date'] ?? null, $event['time'] ?? null]);
  $status = implode(' · ', array_filter([$caption ?? null, ($count ?? '') !== '' ? $count : null, $description ?? null], fn ($part) => $part !== null && $part !== ''));
@endphp
<p style="margin:0 0 14px">
  <strong>{{ $event['title'] }}</strong>
  @if($when)<br>{{ implode(', ', $when) }}@endif
  @if(!empty($event['venue']))<br>{{ $event['venue'] }}@endif
  @if($status !== '')<br>{{ $status }}@endif
  @if(!empty($reference))<br>Reference: {{ $reference }}@endif
</p>
