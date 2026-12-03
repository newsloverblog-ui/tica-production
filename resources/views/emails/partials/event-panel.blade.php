@php
  [$panelBackground, $panelColor] = \App\Support\EmailDesign::colors($tone);
  $image = $event['image'] ?? null;
  $when = array_filter([$event['date'] ?? null, $event['time'] ?? null]);
  $venue = $event['venue'] ?? null;
@endphp
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:0 0 20px;border:1px solid #D9E2F0;border-radius:10px;border-spacing:0;table-layout:fixed">
  <tr>
    <td bgcolor="#F5F7FB" style="padding:16px;border-radius:9px 9px 0 0">
      <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="table-layout:fixed">
        <tr>
          @if($image)
            <td class="email-event-thumbnail" valign="top" width="92" style="width:92px;padding-right:12px">
              <img src="{{ $image }}" alt="" width="80" style="display:block;width:80px;max-width:100%;height:auto;border:0;border-radius:6px">
            </td>
          @endif
          <td valign="top" style="color:#34445B;font-size:13px;line-height:1.55;word-wrap:break-word;overflow-wrap:anywhere">
            <h2 class="email-event-title" style="margin:0 0 6px;color:#0B2447;font-size:22px;font-weight:650;line-height:1.25">{{ $event['title'] }}</h2>
            @if($when)<div>{{ implode(' · ', $when) }}</div>@endif
            @if($venue)<div style="margin-top:2px">{{ $venue }}</div>@endif
          </td>
        </tr>
      </table>
    </td>
  </tr>
  <tr>
    <td bgcolor="{{ $panelBackground }}" style="padding:11px 16px;border-top:1px solid #D9E2F0;border-radius:0 0 9px 9px;color:{{ $panelColor }};font-size:13px;line-height:1.5;word-wrap:break-word;overflow-wrap:anywhere">
      <strong style="font-weight:650">{{ $caption }}</strong>
      @if($count !== null && $count !== '') · {{ $count }} @endif
      @if(!empty($description)) · {{ $description }} @endif
      @if(!empty($reference))<div style="margin-top:3px;color:#0B2447;font-size:12px">{{ $reference }}</div>@endif
    </td>
  </tr>
</table>
