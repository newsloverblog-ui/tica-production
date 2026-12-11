@if($tickets)
  <p style="margin:8px 0 8px;color:#0B2447;font-size:13px;font-weight:bold;letter-spacing:.04em;text-transform:uppercase">{{ count($tickets) === 1 ? 'Your ticket' : 'Your tickets' }}</p>
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:0 0 20px;border-collapse:collapse">
    @foreach($tickets as $ticket)
      <tr>
        @if(!empty($ticket['qr']))
          <td valign="top" width="108" style="width:108px;padding:12px 12px 12px 0;border-top:1px solid #EEF1F6"><img src="{{ $ticket['qr'] }}" width="96" height="96" alt="Ticket QR code" style="display:block;border:0"></td>
        @endif
        <td valign="top" style="padding:12px 0;border-top:1px solid #EEF1F6;color:#374151;font-size:14px;line-height:1.5">
          <div style="color:#111827;font-weight:bold">{{ $ticket['label'] ?? ('Ticket '.$loop->iteration) }}</div>
          @if(($ticket['admissions'] ?? 1) > 1)<div>{{ __('Admit :count', ['count' => $ticket['admissions']]) }}</div>@endif
          @if(!empty($ticket['holder']))<div>{{ $ticket['holder'] }}</div>@endif
          @if(!empty($ticket['reference']))<div style="color:#6B7280;font-size:13px">{{ $ticket['reference'] }}</div>@endif
        </td>
      </tr>
    @endforeach
  </table>
@endif
