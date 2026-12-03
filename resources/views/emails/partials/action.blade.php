@php($buttonColor = $confirmationColor ?? '#0B2447')
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:0 0 15px">
  <tr>
    <td align="center" bgcolor="{{ $buttonColor }}" style="border-radius:7px">
      <a href="{{ $action['url'] }}" style="{{ \App\Support\EmailLayout::actionStyle($buttonColor, empty($isConfirmation) ? 700 : 600) }}">{{ $action['label'] }}</a>
    </td>
  </tr>
</table>
