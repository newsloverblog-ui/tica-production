@php
  $brand = \App\Support\TicaSite::get('branding');
  $brandName = $brand['site_name'] ?: 'TICA';
  $logo = $brand['logo'] ?: '/assets/tica-ui/img/tica-logo.png';
  $logoUrl = \App\Support\TicaSite::imageUrl($logo);
  $logoUrl = str_starts_with($logoUrl, '/') ? url($logoUrl) : $logoUrl;
  $font = 'Arial, Helvetica, sans-serif';
@endphp
{{-- Clean TICA email: logo, one white card, clear sections. Styles are inline so every mail app shows them. --}}
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="color-scheme" content="light">
  <title>{{ $subject }}</title>
  <style>
    .email-copy p { margin: 0 0 14px; }
    .email-copy a { color: #2F5BD8; }
    .email-copy img { max-width: 100%; height: auto; }
    @media only screen and (max-width: 520px) {
      .email-outer { padding: 12px 8px !important; }
      .email-card-pad { padding: 24px 20px !important; }
      .email-head { padding: 20px 20px !important; }
    }
  </style>
</head>
<body style="margin:0;padding:0;background-color:#F4F6FA;color:#374151;font-family:{{ $font }}">
  @if(!empty($preheader))
    <div style="display:none;max-height:0;max-width:0;overflow:hidden;opacity:0;mso-hide:all">{{ $preheader }}</div>
  @endif
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" bgcolor="#F4F6FA">
    <tr>
      <td class="email-outer" align="center" style="padding:28px 16px">
        <!--[if mso]><table role="presentation" width="560" cellspacing="0" cellpadding="0"><tr><td><![endif]-->
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;font-family:{{ $font }}">
          <tr>
            <td bgcolor="#FFFFFF" style="border:1px solid #E5E9F0;border-radius:12px">
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                <tr>
                  <td class="email-head" style="padding:16px 32px 14px 22px;border-bottom:1px solid #EEF1F6">
                    <img src="{{ $logoUrl }}" alt="{{ $brandName }}" width="128" style="display:block;width:128px;max-width:100%;height:auto;border:0;color:#2F5BD8;font-size:20px;font-weight:bold">
                  </td>
                </tr>
                <tr>
                  <td class="email-card-pad email-content" style="padding:28px 32px 30px;color:#374151;font-size:15px;line-height:1.6;word-wrap:break-word;overflow-wrap:anywhere">
                    @yield('email-content')
                  </td>
                </tr>
              </table>
            </td>
          </tr>
          <tr>
            <td align="center" style="padding:18px 12px 6px;color:#6B7280;font-size:12px;line-height:1.6">
              Need help? <a href="{{ route('contact') }}" style="color:#4B5563;text-decoration:underline">Contact {{ $brandName }} support</a><br>
              You received this email about activity on {{ $brandName }}.<br>
              &copy; {{ date('Y') }} {{ $brandName }} &middot;
              <a href="{{ route('tica.policies', ['section' => 'privacy']) }}" style="color:#6B7280;text-decoration:underline">Privacy policy</a> &middot;
              <a href="{{ route('tica.policies', ['section' => 'terms']) }}" style="color:#6B7280;text-decoration:underline">Terms of use</a>
            </td>
          </tr>
        </table>
        <!--[if mso]></td></tr></table><![endif]-->
      </td>
    </tr>
  </table>
</body>
</html>
