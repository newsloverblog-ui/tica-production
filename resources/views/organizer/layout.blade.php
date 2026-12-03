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
    <title>{{ __('Organizer') . ' | ' . $websiteInfo->website_title }}</title>

    {{-- fav icon --}}
    <link rel="shortcut icon" type="image/png" href="{{ asset('assets/admin/img/' . $websiteInfo->favicon) }}">

    {{-- include styles --}}
    @includeIf('organizer.partials.styles')

    {{-- additional style --}}
    @yield('style')
    <link rel="stylesheet" href="{{ asset('assets/tica-ui/css/dashboard-consistency.css') }}?v={{ tica_asset_version('assets/tica-ui/css/dashboard-consistency.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/tica-ui/css/typography.css') }}?v={{ tica_asset_version('assets/tica-ui/css/typography.css') }}">
  </head>

  <body class="tica-control-center tica-organizer orgshell-legacy t-app" data-background-color="white">
    <a class="tica-skip-link" href="#tica-main-content">{{ __('Skip to main content') }}</a>
    {{-- loader start --}}
    <div class="request-loader">
      <img src="{{ asset('assets/admin/img/loader.gif') }}" alt="loader">
    </div>
    {{-- loader end --}}

    <div class="wrapper">
      {{-- The one organiser shell, shared with the TICA app pages. --}}
      @php
        // The shell works out the active item from the address (see components/shell/organizer).
        $shellActive = null;
      @endphp
      <x-shell.organizer :active="$shellActive" :title="trim($__env->yieldContent('page-title')) ?: null" />

      <div class="main-panel">
        <div class="content">
          <main class="page-inner" id="tica-main-content" tabindex="-1">
            @yield('content')
          </main>
        </div>
      </div>
    </div>

    {{-- include scripts --}}
    @includeIf('organizer.partials.scripts')
    @includeIf('organizer.partials.modal')
  </body>
</html>
