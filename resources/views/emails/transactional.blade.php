@extends('emails.layout', [
  'subject' => $subject,
  'preheader' => $frame ? $frame['status'].'.' : null,
  'supportHeading' => $frame['supportHeading'] ?? null,
  'supportCopy' => $frame['supportCopy'] ?? null,
])

@section('email-content')
  @php([$panelBackground, $panelColor] = \App\Support\EmailDesign::colors($frame['tone'] ?? 'info'))
  @include('emails.partials.headline', [
    'headline' => $frame['headline'] ?? $subject,
    'status' => $frame['status'] ?? null,
    'statusColor' => $panelColor,
  ])
  <div class="email-copy" style="overflow-wrap:anywhere">{!! $intro !!}</div>

  @if($frame)
    <div style="height:26px;line-height:26px;font-size:1px" aria-hidden="true">&nbsp;</div>
    @if(!empty($frame['event']['title']))
      @include('emails.partials.event-panel', [
        'event' => $frame['event'], 'tone' => $frame['tone'], 'count' => $frame['value'],
        'caption' => $frame['caption'], 'reference' => $frame['reference'],
      ])
    @else
      <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-bottom:24px;table-layout:fixed">
        <tr>
          <td class="email-status-panel" bgcolor="{{ $panelBackground }}" style="padding:24px;border-radius:9px;overflow-wrap:anywhere">
            <div style="color:{{ $panelColor }};font-size:12px;font-weight:600;letter-spacing:.6px;line-height:1.4;text-transform:uppercase">{{ $frame['caption'] }}</div>
            @if(isset($frame['value']) && $frame['value'] !== '')
              <p style="margin:6px 0 0;color:#0B2447;font-size:{{ preg_match('/^[\p{Sc}\d+−-]/u', (string) $frame['value']) ? '26px' : '19px' }};font-weight:650;line-height:1.28;overflow-wrap:anywhere;letter-spacing:-.5px">{{ $frame['value'] }}</p>
            @endif
            @if(!empty($frame['note']) || !empty($frame['reference']))
              <p style="margin:7px 0 0;color:#34445B;font-size:12px;line-height:1.55">{{ $frame['note'] ?? $frame['reference'] }}</p>
            @endif
          </td>
        </tr>
      </table>
    @endif
  @endif

  @if($action)
    @include('emails.partials.action')
  @endif
  @if($after !== '')
    <div class="email-copy" style="margin:0 0 14px;color:#526079;font-size:12px;line-height:1.5;text-align:center">{!! $after !!}</div>
  @endif
  @include('emails.partials.details', ['detailsTitle' => $frame['detailsTitle'] ?? 'Details'])
@endsection
