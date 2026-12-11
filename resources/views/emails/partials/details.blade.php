@if($details)
  <p style="margin:8px 0 8px;color:#0B2447;font-size:13px;font-weight:bold;letter-spacing:.04em;text-transform:uppercase">{{ $detailsTitle }}</p>
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:0 0 20px;border-collapse:collapse;font-size:14px;line-height:1.5">
    @foreach($details as $label => $value)
      <tr>
        <td valign="top" style="padding:9px 12px 9px 0;border-top:1px solid #EEF1F6;color:#6B7280">{{ $label }}</td>
        <td valign="top" align="right" style="padding:9px 0;border-top:1px solid #EEF1F6;color:#111827;font-weight:{{ $loop->last && count($details) > 1 ? 'bold' : 'normal' }};overflow-wrap:anywhere">{{ $value }}</td>
      </tr>
    @endforeach
  </table>
@endif
