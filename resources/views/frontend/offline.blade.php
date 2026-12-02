<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta http-equiv="X-UA-Compatible" content="ie=edge">
  <title>{{ __('Offline') }}</title>
  <link rel="stylesheet" href="{{ asset('assets/tica-ui/css/typography.css') }}?v={{ tica_asset_version('assets/tica-ui/css/typography.css') }}">
  <style>
    body { margin: 0; min-height: 100vh; box-sizing: border-box; display: grid; place-items: center; padding: 24px; background: #f6f8fc; color: #0b2447; font: var(--tica-text-body, 400 16px/1.6 system-ui, sans-serif); }
    main { box-sizing: border-box; width: min(100%, 440px); padding: clamp(20px, 6vw, 36px); border: 1px solid #d7e0ed; border-radius: 16px; background: #fff; text-align: center; }
    img { display: block; width: min(42%, 130px); height: auto; margin: 0 auto 20px; }
    h1 { margin: 0 0 8px; font: var(--tica-text-interface-section, 700 20px/1.25 system-ui, sans-serif); }
    p { margin: 0; color: var(--tica-text-muted, #536178); }
  </style>
</head>

<body>
  <main>
    <img src="{{ asset('assets/front/images/offline.png') }}" alt="">
    <h1>{{ __("You're offline") }}</h1>
    <p>{{ __('Reconnect to the internet and reload this page.') }}</p>
  </main>
</body>

</html>
