@php
  $brand = \App\Support\TicaSite::get('branding');
@endphp
<a class="tica-footer-brand" href="{{ url('/') }}">
  <img src="{{ \App\Support\TicaSite::imageUrl($brand['logo']) }}" alt="{{ __(':name home', ['name' => $brand['site_name']]) }}" width="96" height="40" loading="lazy">
</a>
