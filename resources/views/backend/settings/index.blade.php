@extends('backend.layout')

@section('content')
  <div class="cr-page">
    <header class="cr-head">
      <div>
        <p class="cr-eyebrow">{{ __('Settings') }}</p>
        <h1>{{ __('Control center') }}</h1>
        <p class="cr-lede">{{ __('Every setting for TICA in one place. Pick an area, or search for the setting you need.') }}</p>
      </div>
      <a class="cr-site" href="{{ route('index') }}" target="_blank" rel="noopener">
        {{ __('View website') }} <i class="fal fa-external-link" aria-hidden="true"></i>
      </a>
    </header>

    @if ($status !== [])
      <section class="cr-status" aria-label="{{ __('Status at a glance') }}">
        @foreach ($status as $item)
          @php $tag = $item['url'] ? 'a' : 'div'; @endphp
          <{{ $tag }} class="cr-stat cr-stat--{{ $item['tone'] }}"@if ($item['url']) href="{{ $item['url'] }}"@endif>
            <span class="cr-stat-label">{{ __($item['label']) }}</span>
            <span class="cr-stat-value"><i aria-hidden="true"></i>{{ __($item['value']) }}</span>
          </{{ $tag }}>
        @endforeach
      </section>
    @endif

    <div class="cr-search">
      <label class="sr-only" for="cr-search-input">{{ __('Search settings') }}</label>
      <i class="fal fa-search" aria-hidden="true"></i>
      <input id="cr-search-input" type="search" autocomplete="off" placeholder="{{ __('Search settings, for example “email” or “fees”') }}">
    </div>
    <p class="cr-empty" id="cr-empty" role="status" hidden>{{ __('No settings match your search.') }}</p>

    @if ($groups === [])
      <p class="cr-empty">{{ __('Your role does not include any settings. Ask a super admin if you need access.') }}</p>
    @else
      <div class="cr-layout">
        <nav class="cr-jump" aria-label="{{ __('Settings areas') }}">
          <ul>
            @foreach ($groups as $group)
              <li><a href="#cr-{{ $group['id'] }}"><i class="fal {{ $group['icon'] }}" aria-hidden="true"></i>{{ __($group['label']) }}</a></li>
            @endforeach
          </ul>
        </nav>

        <div class="cr-groups">
          @foreach ($groups as $group)
            <section class="cr-group" id="cr-{{ $group['id'] }}" aria-labelledby="cr-{{ $group['id'] }}-title">
              <div class="cr-group-head">
                <h2 id="cr-{{ $group['id'] }}-title">{{ __($group['label']) }}</h2>
                <p>{{ __($group['summary']) }}</p>
              </div>
              <ul class="cr-list">
                @foreach ($group['items'] as $item)
                  <li>
                    <a class="cr-row" href="{{ $item['url'] }}">
                      <i class="fal {{ $item['icon'] }}" aria-hidden="true"></i>
                      <span><b>{{ __($item['label']) }}</b><small>{{ __($item['summary']) }}</small></span>
                      <i class="fal fa-chevron-right" aria-hidden="true"></i>
                    </a>
                  </li>
                @endforeach
              </ul>
            </section>
          @endforeach
        </div>
      </div>
    @endif
  </div>
@endsection

@section('script')
  <script>
    (function () {
      var input = document.getElementById('cr-search-input');
      var empty = document.getElementById('cr-empty');
      if (!input) return;
      var groups = [].slice.call(document.querySelectorAll('.cr-group'));
      input.addEventListener('input', function () {
        var term = input.value.trim().toLowerCase();
        var shown = 0;
        groups.forEach(function (group) {
          var title = group.querySelector('h2').textContent.toLowerCase();
          var visible = 0;
          [].forEach.call(group.querySelectorAll('.cr-list > li'), function (row) {
            var match = !term || title.indexOf(term) !== -1 || row.textContent.toLowerCase().indexOf(term) !== -1;
            row.hidden = !match;
            if (match) visible++;
          });
          group.hidden = visible === 0;
          shown += visible;
        });
        empty.hidden = shown !== 0;
      });
    })();
  </script>
@endsection
