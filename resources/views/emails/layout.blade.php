@php
  $brand = \App\Support\TicaSite::get('branding');
  $brandName = $brand['site_name'] ?: 'TICA';
  $font = 'Arial, Helvetica, sans-serif';
@endphp
{{-- Plain email: white page, ordinary text, plain links. No banners, cards or big buttons. --}}
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{{ $subject }}</title>
  <style>
    .email-copy p { margin: 0 0 14px; }
    .email-copy a, .email-content a { color: #1D4ED8; }
    .email-copy img { max-width: 100%; height: auto; }
  </style>
</head>
<body style="margin:0;padding:0;background-color:#FFFFFF;color:#1F2937;font-family:{{ $font }}">
  @if(!empty($preheader))
    <div style="display:none;max-height:0;max-width:0;overflow:hidden;opacity:0;mso-hide:all">{{ $preheader }}</div>
  @endif
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" bgcolor="#FFFFFF">
    <tr>
      <td style="padding:24px 16px">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;font-family:{{ $font }}">
          <tr>
            <td class="email-content" style="color:#1F2937;font-size:15px;line-height:1.6;word-wrap:break-word;overflow-wrap:anywhere">
              @yield('email-content')
              <p style="margin:28px 0 0;padding-top:14px;border-top:1px solid #E5E7EB;color:#6B7280;font-size:12px;line-height:1.6">
                Need help? <a href="{{ route('contact') }}" style="color:#6B7280;text-decoration:underline">Contact {{ $brandName }} support</a>.<br>
                You received this email about activity on {{ $brandName }}.
                <a href="{{ route('tica.policies', ['section' => 'privacy']) }}" style="color:#6B7280;text-decoration:underline">Privacy policy</a> ·
                <a href="{{ route('tica.policies', ['section' => 'terms']) }}" style="color:#6B7280;text-decoration:underline">Terms of use</a>
              </p>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
