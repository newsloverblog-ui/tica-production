@php
  [$panelBackground, $panelColor] = \App\Support\EmailDesign::colors($tone);
  $confirmation = !empty($isConfirmation);
  $image = $event['image'] ?? null;
  $when = array_filter([$event['date'] ?? null, $event['time'] ?? null]);
  $venue = $event['venue'] ?? null;
@endphp
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:0 0 26px;border-radius:10px;border-spacing:0;table-layout:fixed">
  <tr>
    <td bgcolor="#0B2447" @if($image) background="{{ $image }}" @endif style="border-radius:10px 10px 0 0;background-size:cover;background-position:center">
      <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
        <tr>
          <td class="email-event-overlay" height="225" valign="top" style="padding:25px 26px 22px;border-radius:10px 10px 0 0;background-color:rgba(11,36,71,.5);background-image:linear-gradient(90deg,rgba(11,36,71,.8),rgba(11,36,71,.12));color:#FFFFFF">
            <p style="margin:0 0 14px;color:#F2C594;font-size:9px;font-weight:{{ $confirmation ? 600 : 800 }};line-height:1.4;letter-spacing:1px;text-transform:uppercase">{{ $eventEyebrow ?? 'TICA events' }}</p>
            <h2 class="email-event-title{{ $confirmation ? ' email-event-title--confirmation' : '' }}" style="margin:0;color:#FFFFFF;{{ $confirmation ? 'font-size:30px;font-weight:600;line-height:1.25;letter-spacing:-.35px' : 'max-width:78%;font-size:48px;font-weight:800;line-height:1;letter-spacing:-1.8px;text-transform:uppercase' }};overflow-wrap:anywhere">{{ $event['title'] }}</h2>
            @if($when || $venue)
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-top:24px;border-top:1px solid #728097;table-layout:fixed">
                <tr>
                  @if($when)
                    <td valign="top" style="padding:13px 12px 0 0;color:#FFFFFF;font-size:12px;line-height:1.55">
                      <strong style="color:#F2C594;font-size:9px;font-weight:{{ $confirmation ? 600 : 700 }};text-transform:uppercase">When</strong>
                      @foreach($when as $part)<div>{{ $part }}</div>@endforeach
                    </td>
                  @endif
                  @if($venue)
                    <td valign="top" style="padding-top:13px;color:#FFFFFF;font-size:12px;line-height:1.55">
                      <strong style="color:#F2C594;font-size:9px;font-weight:{{ $confirmation ? 600 : 700 }};text-transform:uppercase">Where</strong>
                      <div>{{ $venue }}</div>
                    </td>
                  @endif
                </tr>
              </table>
            @endif
          </td>
        </tr>
      </table>
    </td>
  </tr>
  <tr>
    <td bgcolor="{{ $panelBackground }}" style="position:relative;padding:12px 25px;border-radius:0 0 10px 10px;border-top:1px dashed {{ $panelColor }};color:#0B2447">
      <div aria-hidden="true" style="position:absolute;left:-10px;top:-11px;width:22px;height:22px;border-radius:50%;background-color:#FFFFFF;font-size:0">&nbsp;</div>
      <div aria-hidden="true" style="position:absolute;right:-10px;top:-11px;width:22px;height:22px;border-radius:50%;background-color:#FFFFFF;font-size:0">&nbsp;</div>
      <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
        <tr>
          @if($count !== null && $count !== '')
            <td width="62" style="padding-right:12px;font-size:{{ $confirmation ? '26px' : '34px' }};font-weight:{{ $confirmation ? 600 : 800 }};line-height:1.3;font-variant-numeric:tabular-nums">{{ is_numeric($count) ? str_pad((string) $count, 2, '0', STR_PAD_LEFT) : $count }}</td>
          @endif
          <td style="font-size:11px;line-height:1.4;color:{{ $panelColor }}">
            <strong style="font-weight:{{ $confirmation ? 600 : 700 }};text-transform:uppercase">{{ $caption }}</strong>
            @if(!empty($description))<div>{{ $description }}</div>@endif
          </td>
          @if(!empty($reference))
            <td align="right" style="padding-left:10px;color:#0B2447;font-size:10px;font-weight:{{ $confirmation ? 600 : 700 }};overflow-wrap:anywhere">{{ $reference }}</td>
          @endif
        </tr>
      </table>
    </td>
  </tr>
</table>
