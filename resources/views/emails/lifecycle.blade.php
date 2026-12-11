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
      <p style="margin:0 0 14px">
        @if($message['old_date'])Was: <s>{{ $message['old_date'] }}</s>@endif
        @if($message['old_date'] && $message['new_date'])<br>@endif
        @if($message['new_date'])Now: <strong>{{ $message['new_date'] }}</strong>@endif
      </p>
    @endif
    @if($message['code'])
      <p style="margin:0 0 14px;color:#111827;font-size:24px;font-weight:bold;letter-spacing:.12em" class="code">{{ $message['code'] }}</p>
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
      @include('emails.partials.action', ['action' => $message['secondary_action']])
    @endif
  @endif

  @include('emails.partials.tickets', ['tickets' => $message['tickets']])
  @if($message['notice'])
    <p style="margin:0 0 14px;color:#4B5563">{{ $message['notice'] }}</p>
  @endif
@endsection
