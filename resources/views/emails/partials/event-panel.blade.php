@php
  $when = array_filter([$event['date'] ?? null, $event['time'] ?? null]);
  $status = implode(' · ', array_filter([$caption ?? null, ($count ?? '') !== '' ? $count : null, $description ?? null], fn ($part) => $part !== null && $part !== ''));
@endphp
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:0 0 20px">
  <tr>
    <td bgcolor="#F6F8FC" style="padding:16px 18px;border-left:3px solid #2F5BD8;border-radius:0 8px 8px 0;font-size:14px;line-height:1.6;color:#374151">
      <div style="color:#0B2447;font-size:16px;font-weight:bold;line-height:1.35">{{ $event['title'] }}</div>
      @if($when)<div>{{ implode(', ', $when) }}</div>@endif
      @if(!empty($event['venue']))<div>{{ $event['venue'] }}</div>@endif
      @if($status !== '')<div style="margin-top:6px;color:#0B2447">{{ $status }}</div>@endif
      @if(!empty($reference))<div style="color:#6B7280;font-size:13px">Reference: {{ $reference }}</div>@endif
    </td>
  </tr>
</table>
