@if($details)
  @php($emphasis = empty($isConfirmation) ? 700 : 600)
  <table width="100%" cellspacing="0" cellpadding="0" aria-label="{{ $detailsTitle }}" style="margin-top:16px;border-collapse:collapse;border-top:1px solid #E2E8F1;color:#0B2447;font-size:13px;line-height:1.55">
    <tr>
      <td colspan="2" style="padding:16px 0 10px"><h2 style="margin:0;font-size:17px;font-weight:{{ $emphasis }};line-height:1.3">{{ $detailsTitle }}</h2></td>
    </tr>
    @foreach($details as $label => $value)
      <tr>
        <th scope="row" valign="top" align="left" style="padding:4px 12px 4px 0;color:{{ $loop->last ? '#0B2447' : '#526079' }};font-weight:{{ $loop->last ? $emphasis : 500 }}">{{ $label }}</th>
        <td valign="top" align="right" style="padding:4px 0;font-weight:{{ $loop->last ? $emphasis : 500 }};overflow-wrap:anywhere">{{ $value }}</td>
      </tr>
    @endforeach
  </table>
@endif
