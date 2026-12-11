@if($tickets)
  <p style="margin:0 0 8px"><strong>{{ count($tickets) === 1 ? 'Your ticket' : 'Your tickets' }}</strong></p>
  @foreach($tickets as $ticket)
    <table role="presentation" cellspacing="0" cellpadding="0" style="margin:0 0 12px">
      <tr>
        @if(!empty($ticket['qr']))
          <td valign="top" style="padding:0 12px 0 0"><img src="{{ $ticket['qr'] }}" width="96" height="96" alt="Ticket QR code" style="display:block;border:0"></td>
        @endif
        <td valign="top" style="font-size:14px;line-height:1.5">
          {{ $ticket['label'] ?? ('Ticket '.$loop->iteration) }}
          @if(($ticket['admissions'] ?? 1) > 1)<br>{{ __('Admit :count', ['count' => $ticket['admissions']]) }}@endif
          @if(!empty($ticket['holder']))<br>{{ $ticket['holder'] }}@endif
          @if(!empty($ticket['reference']))<br>{{ $ticket['reference'] }}@endif
        </td>
      </tr>
    </table>
  @endforeach
@endif
