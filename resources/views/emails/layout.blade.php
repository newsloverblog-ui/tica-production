@php
  $brand = \App\Support\TicaSite::get('branding');
  $brandName = $brand['site_name'] ?: 'TICA';
  $defaultLogo = '/assets/tica-ui/img/tica-logo.png';
  $logo = $brand['logo'] ?: $defaultLogo;
  $logoUrl = \App\Support\TicaSite::imageUrl($logo);
  $logoUrl = str_starts_with($logoUrl, '/') ? url($logoUrl) : $logoUrl;
  $font = "'Montserrat', Arial, Helvetica, sans-serif";
@endphp
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{{ $subject }}</title>
  <style>
    @include('emails.partials.fonts')
    .email-copy p { margin: 0 0 10px; font-family: inherit !important; }
    .email-copy p:last-child { margin-bottom: 0; }
    .email-copy a { color: #2F5BD8; }
    .email-copy img { max-width: 100%; height: auto; }
    @media only screen and (max-width: 480px) {
      .email-screen { padding: 16px 10px 0 !important; }
      .email-header, .email-content, .email-footer { padding-left: 20px !important; padding-right: 20px !important; }
      .email-heading { font-size: 25px !important; }
      .email-event-title { font-size: 20px !important; }
      .email-event-thumbnail { width: 64px !important; }
      .email-event-thumbnail img { width: 64px !important; }
      .email-status-panel { padding: 19px !important; }
    }
  </style>
<!--[if mso]>
<style>
body, table, td, th, h1, h2, h3, p, a { font-family: Arial, Helvetica, sans-serif !important; }
</style>
<![endif]-->
</head>
<body style="margin:0;padding:0;background-color:#F0F3F8;color:#0B2447;font-family:{{ $font }}">
  @if(!empty($preheader))
    <div style="display:none;max-height:0;max-width:0;overflow:hidden;opacity:0;mso-hide:all">{{ $preheader }}</div>
  @endif
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" bgcolor="#F0F3F8">
    <tr>
      <td class="email-screen" align="center" style="padding:26px 16px 0">
        <!--[if mso]><table role="presentation" width="576" cellspacing="0" cellpadding="0"><tr><td><![endif]-->
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:576px;font-family:{{ $font }}">
          <tr><td>
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" bgcolor="#FFFFFF" style="border-radius:16px;border-spacing:0">
              <tr>
                <td class="email-header" style="padding:28px 36px 26px">
                  <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                    <tr>
                      <td>
                        <img src="{{ $logoUrl }}" alt="{{ $brandName }}" width="108" style="display:block;width:108px;max-width:100%;height:auto;border:0;color:#0B2447;font-size:18px;font-weight:600">
                      </td>
                    </tr>
                  </table>
                </td>
              </tr>
              <tr>
                <td class="email-content" style="padding:0 36px 30px;color:#34445B;font-size:15px;line-height:1.6;word-wrap:break-word;overflow-wrap:anywhere">
                  @yield('email-content')
                </td>
              </tr>
              <tr>
                <td class="email-footer" bgcolor="#F5F7FA" style="padding:23px 36px;border-radius:0 0 16px 16px;color:#526079;font-size:12px;line-height:1.55">
                  <p style="margin:0 0 6px;color:#0B2447;font-size:14px;font-weight:{{ !empty($isConfirmation) ? 600 : 700 }}">{{ $supportHeading ?? 'We’re here to help.' }}</p>
                  <p style="margin:0 0 6px">{{ $supportCopy ?? 'Get help with your tickets, payments, or account.' }}</p>
                  <a href="{{ route('contact') }}" style="color:#0B2447;font-weight:{{ !empty($isConfirmation) ? 600 : 700 }};text-decoration:underline">Contact {{ $brandName }} support</a>
                </td>
              </tr>
            </table>
          </td></tr>
          <tr><td align="center" style="padding:20px 10px 24px;color:#526079;font-size:12px;line-height:1.55">
            <p style="margin:0 0 5px">You received this email about activity on {{ $brandName }}.</p>
            &copy; {{ date('Y') }} {{ $brandName }} &nbsp;·&nbsp;
            <a href="{{ route('tica.policies', ['section' => 'privacy']) }}" style="color:#526079;text-decoration:underline">Privacy policy</a> &nbsp;·&nbsp;
            <a href="{{ route('tica.policies', ['section' => 'terms']) }}" style="color:#526079;text-decoration:underline">Terms of use</a>
          </td></tr>
        </table>
        <!--[if mso]></td></tr></table><![endif]-->
      </td>
    </tr>
  </table>
</body>
</html>
