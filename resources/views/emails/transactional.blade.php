@extends('emails.layout', [
  'subject' => $subject,
  'preheader' => $frame ? $frame['status'].'.' : null,
])

@section('email-content')
  @include('emails.partials.headline', ['headline' => $subject])
  <div class="email-copy" style="overflow-wrap:anywhere">{!! $intro !!}</div>

  @if($frame)
    @if(!empty($frame['event']['title']))
      @include('emails.partials.event-panel', [
        'event' => $frame['event'], 'count' => $frame['value'],
        'caption' => $frame['caption'], 'reference' => $frame['reference'],
      ])
    @elseif(!empty($frame['caption']) || (isset($frame['value']) && $frame['value'] !== ''))
      <p style="margin:0 0 14px">
        {{ $frame['caption'] }}@if(isset($frame['value']) && $frame['value'] !== ''): <strong>{{ $frame['value'] }}</strong>@endif
        @if(!empty($frame['note']) || !empty($frame['reference']))<br>{{ $frame['note'] ?? $frame['reference'] }}@endif
      </p>
    @endif
  @endif

  @if($action)
    @include('emails.partials.action')
  @endif
  @if($after !== '')
    <div class="email-copy" style="overflow-wrap:anywhere">{!! $after !!}</div>
  @endif
  @include('emails.partials.details', ['detailsTitle' => $frame['detailsTitle'] ?? 'Details'])
@endsection
