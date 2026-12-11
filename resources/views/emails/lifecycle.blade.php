@php($isConfirmation = $message['kind'] === \App\Support\LifecycleMailCatalog::BUYER_ORDER_CONFIRMATION)
@extends('emails.layout', [
  'subject' => $message['subject'],
  'preheader' => $message['preheader'],
])

@section('email-content')
  @include('emails.partials.headline', ['headline' => $isConfirmation ? 'Your booking is confirmed' : $message['title']])

  @if($isConfirmation)
    @include('emails.partials.order-confirmation')
  @else
    <p style="margin:0 0 14px">{{ $message['intro'] }}</p>
    @foreach($message['body'] as $paragraph)
      <p style="margin:0 0 14px">{{ $paragraph }}</p>
    @endforeach

    @if(!empty($message['event']))
      @include('emails.partials.event-panel', ['event' => $message['event'], 'caption' => null, 'count' => null, 'reference' => null])
    @endif

    @if($message['old_date'] || $message['new_date'])
      <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:0 0 20px">
        <tr>
          <td bgcolor="#FEF7EE" style="padding:14px 18px;border-left:3px solid #E39A55;border-radius:0 8px 8px 0;font-size:14px;line-height:1.6">
            @if($message['old_date'])<div style="color:#6B7280">Was: <s>{{ $message['old_date'] }}</s></div>@endif
            @if($message['new_date'])<div style="color:#0B2447;font-size:16px;font-weight:bold">Now: {{ $message['new_date'] }}</div>@endif
          </td>
        </tr>
      </table>
    @endif
    @if($message['code'])
      <p style="margin:0 0 20px;padding:14px 18px;border-radius:8px;background-color:#F6F8FC;color:#0B2447;font-family:'Courier New',Courier,monospace;font-size:26px;font-weight:bold;letter-spacing:.2em;text-align:center" class="code">{{ $message['code'] }}</p>
    @endif
    @if(!empty($message['steps']))
      <ol style="margin:0 0 14px;padding-left:22px">
        @foreach($message['steps'] as $step)<li style="margin:0 0 4px">{{ $step }}</li>@endforeach
      </ol>
    @endif
    @include('emails.partials.details', ['detailsTitle' => 'Details', 'details' => $message['details']])
    @if($message['primary_action'])
      @include('emails.partials.action', ['action' => $message['primary_action']])
    @endif
    @if($message['secondary_action'])
      @include('emails.partials.action', ['action' => $message['secondary_action'], 'secondary' => true])
    @endif
  @endif

  @include('emails.partials.tickets', ['tickets' => $message['tickets']])
  @if($message['notice'])
    <p style="margin:0;padding:12px 16px;border-radius:8px;background-color:#F6F8FC;color:#4B5563;font-size:13px;line-height:1.55">{{ $message['notice'] }}</p>
  @endif
@endsection
