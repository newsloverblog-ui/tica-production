<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale() === 'admin' ? ($defaultLang?->code ?? 'en') : app()->getLocale()) }}">
  <head>
    {{-- required meta tags --}}
    <meta http-equiv="Content-Type" content="text/html" charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, shrink-to-fit=no">

    {{-- csrf-token for ajax request --}}
    <meta name="csrf-token" content="{{ csrf_token() }}">

    {{-- title --}}
    <title>{{ __('Admin') . ' | ' . $websiteInfo->website_title }}</title>

    {{-- fav icon --}}
    <link rel="shortcut icon" type="image/png" href="{{ asset('assets/admin/img/' . $websiteInfo->favicon) }}">

    {{-- include styles --}}
    @includeIf('backend.partials.styles')

    {{-- additional style --}}
    @yield('style')
    <link rel="stylesheet" href="{{ asset('assets/tica-ui/css/human-ui.css') }}?v={{ tica_asset_version('assets/tica-ui/css/human-ui.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/tica-ui/css/dashboard-consistency.css') }}?v={{ tica_asset_version('assets/tica-ui/css/dashboard-consistency.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/tica-ui/css/typography.css') }}?v={{ tica_asset_version('assets/tica-ui/css/typography.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/tica-ui/css/admin-control-room.css') }}?v={{ tica_asset_version('assets/tica-ui/css/admin-control-room.css') }}">
    {{-- Lets admin-motion.js fade cards in; skipped when reduced motion is on. --}}
    <script>if (!navigator.webdriver && !(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches)) document.documentElement.classList.add('adm-motion');</script>
  </head>

  <body class="tica-control-center tica-admin" data-background-color="white">{{-- The TICA design is light-only --}}
    <a class="tica-skip-link" href="#tica-main-content">{{ __('Skip to main content') }}</a>
    {{-- loader start --}}
    <div class="request-loader">
      <img src="{{ asset('assets/admin/img/loader.gif') }}" alt="loader">
    </div>
    {{-- loader end --}}

    <div class="wrapper">
      {{-- top navbar area start --}}
      @includeIf('backend.partials.top-navbar')
      {{-- top navbar area end --}}

      {{-- side navbar area start --}}
      @includeIf('backend.partials.side-navbar')
      {{-- side navbar area end --}}

      <div class="main-panel">
        <div class="content">
          <main class="page-inner" id="tica-main-content" tabindex="-1">
            @if (!request()->routeIs('admin.settings.index') && request()->routeIs(...\App\Support\AdminNavigation::settingsRoutes()) && \Illuminate\Support\Facades\Route::has('admin.settings.index') && (new \App\Support\AdminNavigation())->canOpen('admin.settings.index'))
              <a class="cr-back" href="{{ route('admin.settings.index') }}"><i class="fal fa-arrow-left" aria-hidden="true"></i>{{ __('Control center') }}</a>
            @endif
            @yield('content')
          </main>
        </div>
      </div>
    </div>

    {{-- include scripts --}}
    @includeIf('backend.partials.scripts')
  </body>
</html>
