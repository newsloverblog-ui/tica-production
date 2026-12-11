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
              <li><a href="#cr-{{ $group['id'] }}" data-spy="cr-{{ $group['id'] }}"@if ($loop->first) class="is-active" aria-current="true"@endif><i class="fal {{ $group['icon'] }}" aria-hidden="true"></i>{{ __($group['label']) }}</a></li>
            @endforeach
          </ul>
        </nav>

        <div class="cr-groups">
          @foreach ($groups as $group)
            <section @class(['cr-group', 'cr-group--accent' => $loop->odd === false]) id="cr-{{ $group['id'] }}" aria-labelledby="cr-{{ $group['id'] }}-title">
              <div class="cr-group-head adm-reveal">
                <h2 id="cr-{{ $group['id'] }}-title">{{ __($group['label']) }}</h2>
                <p>{{ __($group['summary']) }}</p>
              </div>
              <ul class="cr-list">
                @foreach ($group['items'] as $item)
                  <li class="adm-reveal">
                    <a class="cr-card" href="{{ $item['url'] }}">
                      <span class="cr-tile"><i class="fal {{ $item['icon'] }}" aria-hidden="true"></i></span>
                      <span class="cr-card-text"><b>{{ __($item['label']) }}</b><small>{{ __($item['summary']) }}</small></span>
                      <i class="fal fa-chevron-right cr-chev" aria-hidden="true"></i>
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
