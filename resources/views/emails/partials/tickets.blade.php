@if($tickets)
  <h2 style="margin:22px 0 8px;color:#0B2447;font-size:17px;font-weight:{{ empty($isConfirmation) ? 700 : 600 }};line-height:1.3">{{ count($tickets) === 1 ? 'Your ticket' : 'Your tickets' }}</h2>
  @foreach($tickets as $ticket)
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:0 0 8px;border:1px solid #E2E8F1;border-radius:8px;border-spacing:0">
      <tr>
        <td style="padding:12px;color:#0B2447;font-size:14px;overflow-wrap:anywhere">
          <strong style="font-weight:{{ empty($isConfirmation) ? 700 : 600 }}">{{ $ticket['label'] ?? ('Ticket '.$loop->iteration) }}</strong>
          @if(($ticket['admissions'] ?? 1) > 1)
            <div style="color:#526079;font-size:12px">{{ __('Admit :count', ['count' => $ticket['admissions']]) }}</div>
          @endif
          @if(!empty($ticket['holder']))<div style="color:#526079;font-size:12px">{{ $ticket['holder'] }}</div>@endif
          @if(!empty($ticket['reference']))<div style="color:#526079;font-size:12px">{{ $ticket['reference'] }}</div>@endif
        </td>
        @if(!empty($ticket['qr']))
          <td width="84" align="right" style="padding:8px">
            <img src="{{ $ticket['qr'] }}" width="84" height="84" alt="Ticket QR code" style="display:block;border:0">
          </td>
        @endif
      </tr>
    </table>
  @endforeach
@endif
