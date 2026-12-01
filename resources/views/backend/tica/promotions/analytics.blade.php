@php
  $money = fn ($amount) => $analytics['currency'].' '.number_format((float) $amount, 2);
  $rate = fn ($value) => $value === null ? '—' : number_format($value, 1).'%';
  $peak = max(1, collect($analytics['bars'])->max('revenue'));
  $rows = $analytics['rows'];
  $export = ['section' => 'analytics', 'plan' => $analytics['plan'], 'from' => $analytics['from'], 'to' => $analytics['to'], 'export' => 'csv'];
@endphp
<header class="po-header">
  <div>
    <a class="po-back" href="{{ route('admin.advertise.tica_promotions') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i>{{ __('Plans & pricing') }}</a>
    <h1>{{ __('Plan analytics') }}</h1><p>{{ __('See who is using each package and how event promotions perform.') }}</p>
  </div>
  <a class="po-button" href="{{ route('admin.advertise.tica_promotions', $export) }}"><i class="fas fa-file-export" aria-hidden="true"></i>{{ __('Export report') }}</a>
</header>

<form method="get" action="{{ route('admin.advertise.tica_promotions') }}" class="po-box po-filters">
  <input type="hidden" name="section" value="analytics">
  <h2>{{ __('Promotion packages') }}</h2>
  <div class="po-filter-fields">
    <label>{{ __('Package') }}<select name="plan"><option value="">{{ __('All packages') }}</option>
      @foreach ($plans as $package)
        <option value="{{ $package->id }}" @selected((int) $analytics['plan'] === $package->id)>{{ $package->name }}</option>
      @endforeach
    </select></label>
    <label>{{ __('From') }}<input type="date" name="from" value="{{ $analytics['from'] }}" required></label>
    <label>{{ __('Through') }}<input type="date" name="to" value="{{ $analytics['to'] }}" required></label>
    <button type="submit" class="po-button">{{ __('Apply filters') }}</button>
  </div>
</form>

<div class="po-metrics">
  @foreach ([
    [__('Promotion revenue'), $money($analytics['revenue']), trans_choice(':count paid purchase|:count paid purchases', $analytics['purchases'])],
    [__('Active campaigns'), number_format($analytics['active']), __('Currently running')],
    [__('Attributed ticket orders'), number_format($analytics['orders']), __('Recorded in the selected period')],
    [__('Return on ad spend'), $analytics['roas'] === null ? '—' : number_format($analytics['roas'], 1).'×', __(':sales attributed sales', ['sales' => $money($analytics['sales'])])],
  ] as [$label, $value, $detail])
    <article class="po-box po-metric"><h2>{{ $label }}</h2><strong>{{ $value }}</strong><p>{{ $detail }}</p></article>
  @endforeach
</div>

<div class="po-analytics-grid">
  <section class="po-box po-padded" aria-labelledby="po-chart-title">
    <h2 id="po-chart-title">{{ __('Promotion revenue') }}</h2>
    <p>{{ __('Paid purchases · :currency', ['currency' => $analytics['currency']]) }}</p>
    <ul class="po-chart">
      @foreach ($analytics['bars'] as $bar)
        <li><div class="po-chart-track"><div class="po-chart-bar" style="--height: {{ $bar['revenue'] / $peak * 100 }}%"><span>{{ $money($bar['revenue']) }}</span></div></div><small>{{ $bar['label'] }}</small></li>
      @endforeach
    </ul>
  </section>
  <section class="po-box po-padded" aria-labelledby="po-performance-title">
    <h2 id="po-performance-title">{{ __('Placement performance') }}</h2>
    <dl class="po-breakdown">
      <div><dt>{{ __('Impressions') }}</dt><dd>{{ number_format($analytics['impressions']) }}</dd></div>
      <div><dt>{{ __('Clicks') }}</dt><dd>{{ number_format($analytics['clicks']) }}</dd></div>
      <div><dt>{{ __('Click-through rate') }}</dt><dd>{{ $rate($analytics['ctr']) }}</dd></div>
      <div><dt>{{ __('Click-to-order rate') }}</dt><dd>{{ $rate($analytics['conversion']) }}</dd></div>
    </dl>
  </section>
</div>

<section class="po-box" aria-labelledby="po-buyers-title">
  <div class="po-section-head po-table-heading">
    <h2 id="po-buyers-title">{{ __('Who is using these packages?') }}</h2>
    <a class="po-link" href="{{ route('admin.advertise.tica_promotions', ['section' => 'campaigns']) }}">{{ __('View all campaigns') }}</a>
  </div>
  <div class="po-table">
    <table>
      <thead><tr><th scope="col">{{ __('Organizer / Event') }}</th><th scope="col">{{ __('Package / Period') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Paid') }}</th><th scope="col">{{ __('Ticket orders') }}</th><th scope="col">{{ __('Attributed sales') }}</th></tr></thead>
      <tbody>
        @forelse ($rows as $campaign)
          <tr>
            <th scope="row">{{ $campaign->organizer?->username ?? __('Organizer') }}<small>{{ $campaign->event?->information?->title ?? __('Event') }}</small></th>
            <td>{{ $campaign->plan?->name ?? __('Package') }}<small>{{ $campaign->starts_at?->format('j M') }} – {{ $campaign->ends_at?->format('j M Y') }}</small></td>
            <td class="po-status">{{ \Illuminate\Support\Str::headline($campaign->status) }}</td>
            <td>{{ $money($campaign->price) }}</td><td>{{ number_format($campaign->report_orders) }}</td><td>{{ $money($campaign->report_sales ?? 0) }}</td>
          </tr>
        @empty
          <tr><td colspan="6" class="po-empty">{{ __('No paid purchases in this date range.') }}</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
  @if ($rows->hasPages())<div class="po-padded">{{ $rows->links() }}</div>@endif
</section>
<p class="po-report-note">{{ __('Revenue and attributed sales are reported in :currency. The purchases table uses payment dates. Placement performance uses activity dates.', ['currency' => $analytics['currency']]) }}</p>
