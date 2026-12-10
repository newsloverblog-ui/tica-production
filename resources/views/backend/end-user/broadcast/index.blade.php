@extends('backend.layout')

@section('style')
  <link rel="stylesheet" href="{{ asset('assets/tica-ui/css/admin-directory.css') }}?v={{ tica_asset_version('assets/tica-ui/css/admin-directory.css') }}">
@endsection

@section('content')
  @php
    $selected = old('audience', $audience);
    $verifiedOnly = (bool) old('verified_only', false);
    $audiences = [
      'everyone' => [__('Everyone'), __('All active customers and organizers'), 'fas fa-globe-africa'],
      'customers' => [__('Customers'), __('People who buy tickets'), 'fas fa-user-friends'],
      'organizers' => [__('Organizers'), __('People who run events'), 'fas fa-user-tie'],
    ];
    $countFor = fn (string $key, bool $verified) => match ($key) {
      'customers' => $counts[$verified ? 'customers_verified' : 'customers'],
      'organizers' => $counts[$verified ? 'organizers_verified' : 'organizers'],
      default => $counts[$verified ? 'customers_verified' : 'customers'] + $counts[$verified ? 'organizers_verified' : 'organizers'],
    };
    $countTable = [];
    foreach (array_keys($audiences) as $key) {
      $countTable[$key] = [$countFor($key, false), $countFor($key, true)];
    }
  @endphp

  <div class="tica-directory-page audience-compose-page broadcast-page">
    <header class="directory-page-header">
      <div>
        <h1>{{ __('Message everyone') }}</h1>
        <p>{{ __('Send one email to all your customers, all your organizers, or both. Emails go out in the background, so you can leave this page.') }}</p>
      </div>
    </header>

    <form class="broadcast-form" action="{{ route('admin.broadcast.store') }}" method="POST"
      data-counts="{{ json_encode($countTable) }}">
      @csrf

      <section class="directory-surface broadcast-step">
        <div class="broadcast-step__head"><span>1</span><h2>{{ __('Who should get it?') }}</h2></div>
        <div class="broadcast-audiences" role="radiogroup" aria-label="{{ __('Audience') }}">
          @foreach ($audiences as $key => [$label, $hint, $icon])
            <label class="broadcast-audience">
              <input type="radio" name="audience" value="{{ $key }}" @checked($selected === $key)>
              <span class="broadcast-audience__body">
                <i class="{{ $icon }}" aria-hidden="true"></i>
                <strong>{{ $label }}</strong>
                <small>{{ $hint }}</small>
                <em><span data-count-for="{{ $key }}">{{ number_format($countFor($key, $verifiedOnly)) }}</span> {{ __('people') }}</em>
              </span>
            </label>
          @endforeach
        </div>
        <div class="broadcast-options">
          <label class="broadcast-check">
            <input type="checkbox" name="verified_only" value="1" @checked($verifiedOnly)>
            <span>{{ __('Only people who verified their email') }}</span>
          </label>
          <label class="broadcast-check" data-organizer-option>
            <input type="checkbox" name="notify_dashboard" value="1" @checked(old('notify_dashboard', true))>
            <span>{{ __('Also show it in organizers’ dashboard notifications') }}</span>
          </label>
        </div>
      </section>

      <section class="directory-surface broadcast-step">
        <div class="broadcast-step__head"><span>2</span><h2>{{ __('Write your message') }}</h2></div>
        <div class="audience-compose-fields">
          <label for="broadcast-subject">{{ __('Subject') }}</label>
          <input id="broadcast-subject" type="text" name="subject" maxlength="160" value="{{ old('subject') }}" placeholder="{{ __('For example: New features on TICA this month') }}" required>
          @error('subject')<p class="audience-field-error">{{ $message }}</p>@enderror

          <label for="broadcast-message">{{ __('Message') }}</label>
          <textarea id="broadcast-message" class="broadcast-textarea" name="message" rows="10" maxlength="10000" placeholder="{{ __('Write your message. Each email starts with “Hello,” and ends with your site name.') }}" required>{{ old('message') }}</textarea>
          @error('message')<p class="audience-field-error">{{ $message }}</p>@enderror
        </div>
        <footer class="audience-compose-actions">
          <span class="broadcast-summary">{{ __('Will send to') }} <strong data-send-count>{{ number_format($countFor($selected, $verifiedOnly)) }}</strong> {{ __('people') }}</span>
          <button class="directory-btn directory-btn--primary" type="submit"><i class="far fa-paper-plane" aria-hidden="true"></i>{{ __('Send message') }}</button>
        </footer>
      </section>
    </form>

    <section class="directory-surface audience-campaigns">
      <div class="audience-compose-heading"><div><h2>{{ __('Recent messages') }}</h2><p>{{ __('Delivery progress for the latest emails sent from this page and the newsletter.') }}</p></div></div>
      <div class="directory-table-wrap"><table class="directory-table"><thead><tr><th>{{ __('Subject') }}</th><th>{{ __('Recipients') }}</th><th>{{ __('Sent') }}</th><th>{{ __('Failed') }}</th><th>{{ __('Status') }}</th><th>{{ __('Queued') }}</th></tr></thead><tbody>
        @forelse ($campaigns as $campaign)
          <tr>
            <td data-label="{{ __('Subject') }}"><strong>{{ $campaign->subject }}</strong></td>
            <td data-label="{{ __('Recipients') }}">{{ number_format($campaign->total_count) }}</td>
            <td data-label="{{ __('Sent') }}">{{ number_format($campaign->sent_count) }}</td>
            <td data-label="{{ __('Failed') }}">{{ number_format($campaign->failed_count) }}</td>
            <td data-label="{{ __('Status') }}"><span class="directory-status directory-status--{{ $campaign->status === 'completed' ? 'ready' : ($campaign->status === 'partial_failed' ? 'failed' : 'queued') }}">{{ __(str_replace('_', ' ', ucfirst($campaign->status))) }}</span></td>
            <td data-label="{{ __('Queued') }}">{{ optional($campaign->created_at)->format('j M Y, H:i') }}</td>
          </tr>
        @empty
          <tr><td colspan="6"><div class="directory-empty"><i class="far fa-paper-plane" aria-hidden="true"></i><strong>{{ __('Nothing sent yet') }}</strong><span>{{ __('Messages you send will appear here with their delivery progress.') }}</span></div></td></tr>
        @endforelse
      </tbody></table></div>
    </section>
  </div>
@endsection

@section('script')
  <script>
    (function () {
      var form = document.querySelector('.broadcast-form');
      if (!form) return;
      var counts = JSON.parse(form.dataset.counts || '{}');
      var fmt = function (n) { return Number(n).toLocaleString(); };

      function refresh() {
        var verified = form.querySelector('[name="verified_only"]').checked ? 1 : 0;
        var audience = (form.querySelector('[name="audience"]:checked') || {}).value || 'everyone';
        form.querySelectorAll('[data-count-for]').forEach(function (el) {
          el.textContent = fmt((counts[el.dataset.countFor] || [0, 0])[verified]);
        });
        form.querySelector('[data-send-count]').textContent = fmt((counts[audience] || [0, 0])[verified]);
        form.querySelector('[data-organizer-option]').hidden = audience === 'customers';
      }

      form.addEventListener('change', refresh);
      form.addEventListener('submit', function (event) {
        var total = form.querySelector('[data-send-count]').textContent;
        if (!window.confirm('Send this email to ' + total + ' people? This cannot be undone.')) event.preventDefault();
      });
      refresh();
    })();
  </script>
@endsection
