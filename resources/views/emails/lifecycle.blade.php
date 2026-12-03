@php($isConfirmation = $message['kind'] === \App\Support\LifecycleMailCatalog::BUYER_ORDER_CONFIRMATION)
@php($confirmationColor = $isConfirmation ? \App\Support\EmailDesign::PRIMARY : null)
@extends('emails.layout', [
  'subject' => $message['subject'],
  'preheader' => $message['preheader'],
  'isConfirmation' => $isConfirmation,
  'supportHeading' => $isConfirmation ? 'All set for a great night.' : null,
])

@section('email-content')
  @include('emails.partials.headline', [
    'headline' => $isConfirmation ? 'You’re in.|Let the night begin.' : $message['title'],
    'status' => $isConfirmation ? 'Booking approved' : null,
    'statusColor' => $confirmationColor,
  ])

  @if($isConfirmation)
    @include('emails.partials.order-confirmation')
  @else
    <p style="margin:0 0 14px">{{ $message['intro'] }}</p>
    @foreach($message['body'] as $paragraph)
      <p style="margin:0 0 14px">{{ $paragraph }}</p>
    @endforeach

    @if(!empty($message['event']))
      <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:20px 0;border:1px solid #E2E8F1;border-radius:9px;border-spacing:0">
        @if(!empty($message['event']['image']))
          <tr><td><img src="{{ $message['event']['image'] }}" alt="" width="542" style="display:block;width:100%;max-width:542px;height:auto;border:0;border-radius:8px 8px 0 0"></td></tr>
        @endif
        <tr><td style="padding:14px 16px">
          <h2 style="margin:0;color:#0B2447;font-size:17px;line-height:1.3">{{ $message['event']['title'] }}</h2>
          @if(!empty($message['event']['date']) || !empty($message['event']['time']))
            <div style="margin-top:4px;color:#526079;font-size:13px">{{ implode(' · ', array_filter([$message['event']['date'] ?? null, $message['event']['time'] ?? null])) }}</div>
          @endif
          @if(!empty($message['event']['venue']))
            <div style="margin-top:4px;color:#526079;font-size:13px">{{ $message['event']['venue'] }}</div>
          @endif
        </td></tr>
      </table>
    @endif

    @if($message['old_date'] || $message['new_date'])
      <div style="margin:18px 0;padding:14px 16px;border-radius:8px;background-color:#F3F6FB">
        @if($message['old_date'])<div style="color:#526079;text-decoration:line-through">{{ $message['old_date'] }}</div>@endif
        @if($message['new_date'])<div style="color:#0B2447;font-size:18px;font-weight:600">{{ $message['new_date'] }}</div>@endif
      </div>
    @endif
    @if($message['code'])
      <div style="margin:18px 0;padding:14px;text-align:center;border:1px dashed #E39A55;border-radius:8px;background-color:#FEF7EE;color:#0B2447;font-size:28px;font-weight:650;letter-spacing:.12em" class="code">{{ $message['code'] }}</div>
    @endif
    @if(!empty($message['steps']))
      <ol style="margin:18px 0;padding-left:24px">
        @foreach($message['steps'] as $step)<li style="margin:0 0 5px">{{ $step }}</li>@endforeach
      </ol>
    @endif
    @if(!empty($message['details']))
      <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:16px 0;border-collapse:collapse;font-size:13px;line-height:1.5">
        @foreach($message['details'] as $label => $value)
          <tr>
            <td valign="top" style="padding:8px 12px 8px 0;border-bottom:1px solid #E2E8F1;color:#526079">{{ $label }}</td>
            <td valign="top" align="right" style="padding:8px 0;border-bottom:1px solid #E2E8F1;color:#0B2447;font-weight:700">{{ $value }}</td>
          </tr>
        @endforeach
      </table>
    @endif
    @if($message['primary_action'])
      @include('emails.partials.action', ['action' => $message['primary_action']])
    @endif
    @if($message['secondary_action'])
      <a href="{{ $message['secondary_action']['url'] }}" style="display:inline-block;margin:4px 0;padding:10px 12px;color:{{ \App\Support\EmailDesign::PRIMARY }};font-size:14px;font-weight:600;text-decoration:underline">{{ $message['secondary_action']['label'] }}</a>
    @endif
  @endif

  @include('emails.partials.tickets', ['tickets' => $message['tickets']])
  @if($message['notice'])
    <div style="margin-top:16px;padding:12px 14px;border-radius:8px;background-color:#F3F6FB;color:#34445B;font-size:13px;line-height:1.5">{{ $message['notice'] }}</div>
  @endif
@endsection
