@if(!empty($secondary))
  <p style="margin:0 0 16px"><a href="{{ $action['url'] }}" style="color:#2F5BD8;font-weight:bold;text-decoration:underline">{{ $action['label'] }}</a></p>
@else
  <table role="presentation" cellspacing="0" cellpadding="0" style="margin:4px 0 20px">
    <tr>
      <td bgcolor="#2F5BD8" style="border-radius:8px">
        <a href="{{ $action['url'] }}" style="display:inline-block;padding:12px 22px;border-radius:8px;background-color:#2F5BD8;color:#FFFFFF;font-size:15px;font-weight:bold;line-height:1.2;text-decoration:none">{{ $action['label'] }}</a>
      </td>
    </tr>
  </table>
@endif
