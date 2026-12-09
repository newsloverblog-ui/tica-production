<!DOCTYPE html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('Document not available') }} | TICA</title>
    <link rel="stylesheet" href="{{ asset('assets/tica-ui/css/typography.css') }}?v={{ tica_asset_version('assets/tica-ui/css/typography.css') }}">
    <style>
      body{margin:0;min-height:100vh;display:grid;place-items:center;background:#F5F7FC;color:#0F172A;font:var(--tica-text-body);padding:24px;box-sizing:border-box}
      .box{box-sizing:border-box;max-width:460px;width:100%;background:#fff;border:1px solid #D7E0ED;border-radius:16px;padding:clamp(20px,5vw,32px);text-align:center}
      .ic{width:56px;height:56px;margin:0 auto 16px;border-radius:14px;background:#FFF3EA;color:#B4682E;display:grid;place-items:center}
      .ic svg{width:28px;height:28px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
      h1{margin:0 0 8px;font:var(--tica-text-interface-section)}
      p{margin:0 0 24px;color:var(--tica-text-muted);text-wrap:pretty}
      .file{display:inline-block;margin:0 0 12px;padding:4px 10px;border-radius:8px;background:#F1F4F9;color:#526079;font-size:13px;overflow-wrap:anywhere}
      a{display:inline-flex;align-items:center;justify-content:center;min-height:46px;padding:0 22px;border-radius:12px;background:var(--tica-primary);color:#fff;font:var(--tica-text-button);text-decoration:none}
      a:hover{background:var(--tica-primary-hover)}
      a:focus-visible{outline:2px solid var(--tica-primary);outline-offset:3px}
    </style>
  </head>
  <body>
    <main class="box">
      <div class="ic" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="M9.5 13.5l5 5m0-5l-5 5"/></svg></div>
      <h1>{{ $title ?? __('Document not available') }}</h1>
      @isset($file)<p class="file">{{ $file }}</p>@endisset
      <p>{{ $message }}</p>
      <a href="{{ $backUrl }}">{{ $backLabel }}</a>
    </main>
  </body>
</html>
