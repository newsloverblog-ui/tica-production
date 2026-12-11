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
    @elseif(isset($frame['value']) && $frame['value'] !== '')
      <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:4px 0 20px">
        <tr>
          <td bgcolor="#F6F8FC" style="padding:16px 18px;border-left:3px solid #2F5BD8;border-radius:0 8px 8px 0;font-size:14px;line-height:1.6;color:#374151">
            @if(!empty($frame['caption']))<div style="color:#6B7280;font-size:13px">{{ $frame['caption'] }}</div>@endif
            @if(isset($frame['value']) && $frame['value'] !== '')<div style="color:#0B2447;font-size:18px;font-weight:bold;line-height:1.35">{{ $frame['value'] }}</div>@endif
            @if(!empty($frame['note']) || !empty($frame['reference']))<div style="color:#6B7280;font-size:13px">{{ $frame['note'] ?? $frame['reference'] }}</div>@endif
          </td>
        </tr>
      </table>
    @endif
  @endif

  @if($action)
    @include('emails.partials.action')
  @endif
  @if($after !== '')
    <div class="email-copy" style="color:#4B5563;overflow-wrap:anywhere">{!! $after !!}</div>
  @endif
  @include('emails.partials.details', ['detailsTitle' => $frame['detailsTitle'] ?? 'Details'])
@endsection
