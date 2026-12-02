<!DOCTYPE html>
<html lang="en">
  <head>
    {{-- required meta tags --}}
    <meta charset="utf-8">
    <meta http-equiv="x-ua-compatible" content="ie=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">

    {{-- title --}}
    <title>{{ 'Maintenance Mode | ' . config('app.name') }}</title>

    {{-- fav icon --}}
    <link rel="shortcut icon" type="image/png" href="{{ asset('assets/admin/img/' . $websiteInfo->favicon) }}">

    {{-- bootstrap css --}}
    <link rel="stylesheet" href="{{ asset('assets/admin/css/bootstrap.min.css') }}">

    {{-- 503 css --}}
    <link rel="stylesheet" href="{{ asset('assets/admin/css/503.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/tica-ui/css/typography.css') }}?v={{ tica_asset_version('assets/tica-ui/css/typography.css') }}">
  </head>

  <body>
    <main class="container">
      <div class="content">
        <div class="row mt-4">
          <div class="col-lg-4 offset-lg-4">
            <div class="maintanance-img-wrapper">
              <img src="{{ asset('assets/admin/img/' . $info->maintenance_img) }}" alt="">
            </div>
          </div>
        </div>

        <div class="row mt-3">
          <div class="col-lg-8 offset-lg-2">
            <h1 class="maintanance-txt">{!! nl2br($info->maintenance_msg) !!}</h1>
          </div>
        </div>
      </div>
    </main>
  </body>
</html>
