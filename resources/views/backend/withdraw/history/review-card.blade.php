  @php
    $account = $item->payoutAccount;
    $currency = $account?->currency ?? $currencyInfo->base_currency_text ?? 'NGN';
    $money = fn ($amount) => number_format((float) $amount, 2) . ' ' . $currency;
    $transfer = $item->latestPayoutTransfer;
    $asDialog = $asDialog ?? request()->boolean('dialog');
    $organizerName = $item->organizer?->username ?? __('Organizer unavailable');
    $initials = mb_strtoupper(mb_substr((string) ($item->organizer?->username ?? '?'), 0, 2));
    $accountStatus = (string) ($account?->status ?? '');
    $accountVerified = in_array($accountStatus, ['verified', 'active', 'approved'], true);
  @endphp

  <div data-payout-review class="payout-card">
    {{-- 1. Who is asking, and where the request stands --}}
    <header class="withdraw-review__header payout-card__top">
      <div class="payout-card__who">
        <span class="payout-card__avatar" aria-hidden="true">{{ $initials }}</span>
        <div>
          @if ($asDialog)
            <h2 class="payout-card__title" id="withdraw-review-title" tabindex="-1">{{ __('Payout request') }}</h2>
          @else
            <h1 class="payout-card__title" id="withdraw-review-title">{{ __('Payout request') }}</h1>
          @endif
          <p class="payout-card__sub">
            <span>{{ $organizerName }}</span>
            <span>{{ $item->created_at?->translatedFormat('j M Y, H:i') ?? '—' }}</span>
            <bdi>{{ $item->withdraw_id }}</bdi>
          </p>
        </div>
      </div>
      <div class="payout-card__status">@include('backend.withdraw.history.status')</div>
    </header>

    @unless (request()->boolean('dialog'))
      @include('backend.withdraw.history.notices')
    @endunless

    {{-- 2. The money: one big number, with how it was worked out --}}
    <section class="payout-card__amount" aria-label="{{ __('Amount') }}">
      <div>
        <span class="payout-card__label">{{ __('Amount to send') }}</span>
        <strong class="payout-card__figure t-num">{{ $money($item->payable_amount) }}</strong>
      </div>
      <dl class="payout-card__breakdown">
        <div><dt>{{ __('Requested') }}</dt><dd class="t-num">{{ $money($item->amount) }}</dd></div>
        <div><dt>{{ __('Withdrawal fee') }}</dt><dd class="t-num">− {{ $money($item->total_charge) }}</dd></div>
      </dl>
    </section>

    <div class="payout-card__grid">
      {{-- 3. Where it goes --}}
      <section class="payout-card__panel" aria-labelledby="payout-destination-title">
        <h3 class="payout-card__panel-title" id="payout-destination-title">{{ __('Send to') }}</h3>
        @if ($account)
          <div class="payout-card__bank">
            <span class="payout-card__bank-icon" aria-hidden="true"><i class="fas fa-university"></i></span>
            <div>
              <strong>{{ $account->resolved_account_name ?? '—' }}</strong>
              <span>{{ $account->bank_name }}</span>
              <span class="t-num"><bdi>{{ $account->maskedNumber() }}</bdi></span>
            </div>
          </div>
          <p class="payout-card__chips">
            <span class="payout-card__chip payout-card__chip--{{ $accountVerified ? 'ok' : 'warn' }}">
              <i class="fas fa-{{ $accountVerified ? 'check-circle' : 'exclamation-circle' }}" aria-hidden="true"></i>
              {{ __(ucfirst(str_replace('_', ' ', $accountStatus ?: 'unknown'))) }}
            </span>
            @if ($account->provider)
              <span class="payout-card__chip">{{ ucfirst((string) $account->provider) }}</span>
            @endif
            @if ($item->method)
              <span class="payout-card__chip">{{ $item->method->name }}</span>
            @endif
          </p>
        @else
          <p class="payout-card__empty">{{ __('No verified payout account is linked to this request.') }}</p>
        @endif
      </section>

      {{-- 4. What the admin does next --}}
      <section class="payout-card__panel payout-card__panel--decision withdraw-review__decision" aria-labelledby="withdraw-next-step">
        <h3 class="payout-card__panel-title" id="withdraw-next-step">{{ __('Your decision') }}</h3>
        @include('backend.withdraw.history.view')
      </section>
    </div>

    {{-- 5. History, only when there is some --}}
    @if ($transfer || $item->decision_reason || $item->paid_at || $item->payout_reference)
      <section class="payout-card__activity" aria-labelledby="withdraw-activity">
        <h3 class="payout-card__panel-title" id="withdraw-activity">{{ __('Activity') }}</h3>
        <dl class="payout-card__facts">
          @if ($transfer)
            <div><dt>{{ __('Transfer') }}</dt><dd>{{ __(ucfirst(str_replace('_', ' ', $transfer->status))) }}@if ($transfer->release_source) · {{ $transfer->release_source === 'automatic' ? __('Automatic') : __('Manual') }}@endif</dd></div>
            <div><dt>{{ __('Reference') }}</dt><dd><code><bdi>{{ $transfer->reference }}</bdi></code></dd></div>
            @if ($transfer->last_error)
              <div class="payout-card__facts-wide"><dt>{{ __('Provider message') }}</dt><dd>{{ $transfer->last_error }}</dd></div>
            @endif
          @endif
          @if ($item->payout_reference && $item->payout_reference !== $transfer?->reference)
            <div><dt>{{ __('Recorded payment reference') }}</dt><dd><code><bdi>{{ $item->payout_reference }}</bdi></code></dd></div>
          @endif
          @if ($item->paid_at)
            <div><dt>{{ __('Paid on') }}</dt><dd>{{ $item->paid_at->translatedFormat('j M Y, H:i') }}</dd></div>
          @endif
          @if ($item->decision_reason)
            <div class="payout-card__facts-wide"><dt>{{ __('Review note') }}</dt><dd>{{ $item->decision_reason }}</dd></div>
          @endif
        </dl>
      </section>
    @endif
  </div>
