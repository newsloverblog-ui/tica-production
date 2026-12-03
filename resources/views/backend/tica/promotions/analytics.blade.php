@php
  $money = fn ($amount) => $analytics['currency'].' '.number_format((float) $amount, 2);
@endphp
<section class="po-box po-statistics" id="promotion-statistics" aria-labelledby="po-statistics-title">
  <div class="po-section-head">
    <div>
      <h2 id="po-statistics-title">{{ __('Plan performance') }}</h2>
      <p>{{ __(':from to :to · :currency', ['from' => \Carbon\Carbon::parse($analytics['from'])->translatedFormat('j M Y'), 'to' => \Carbon\Carbon::parse($analytics['to'])->translatedFormat('j M Y'), 'currency' => $analytics['currency']]) }}</p>
    </div>
    <form class="po-filter-fields" method="get" action="{{ route('admin.advertise.tica_promotions') }}#promotion-statistics">
      <label>{{ __('Package') }}<select name="plan"><option value="">{{ __('All packages') }}</option>
        @foreach ($plans as $package)
          <option value="{{ $package->id }}" @selected((int) $analytics['plan'] === $package->id)>{{ $package->name }}</option>
        @endforeach
      </select></label>
      <label>{{ __('From') }}<input type="date" name="from" value="{{ $analytics['from'] }}" required></label>
      <label>{{ __('Through') }}<input type="date" name="to" value="{{ $analytics['to'] }}" required></label>
      <button type="submit" class="po-button">{{ __('Apply filters') }}</button>
    </form>
  </div>

  <dl class="po-metrics">
    @foreach ([
      [__('Promotion revenue'), $money($analytics['revenue']), trans_choice(':count paid purchase|:count paid purchases', $analytics['purchases'])],
      [__('Live promotions'), number_format($analytics['active']), __('Running now')],
      [__('Attributed ticket orders'), number_format($analytics['orders']), __('In the selected period')],
      [__('Return on ad spend'), $analytics['roas'] === null ? '—' : number_format($analytics['roas'], 1).'×', __(':sales attributed sales', ['sales' => $money($analytics['sales'])])],
    ] as [$label, $value, $detail])
      <div class="po-metric">
        <dt>{{ $label }}</dt>
        <dd><strong>{{ $value }}</strong><span>{{ $detail }}</span></dd>
      </div>
    @endforeach
  </dl>
</section>
