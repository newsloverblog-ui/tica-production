<header class="po-header">
  <div>
    <h1>{{ __('Plans & pricing') }}</h1>
    <p>{{ __('Manage one-time packages that give an event more visibility.') }}</p>
  </div>
  <div class="po-header-actions">
    <a class="po-button" href="{{ route('admin.advertise.tica_promotions', ['section' => 'analytics']) }}"><i class="fas fa-chart-bar" aria-hidden="true"></i>{{ __('View analytics') }}</a>
    <a class="po-button po-primary" href="{{ route('admin.advertise.tica_promotions', ['section' => 'editor']) }}"><i class="fas fa-plus" aria-hidden="true"></i>{{ __('Create promotion') }}</a>
  </div>
</header>

<section class="po-box" aria-labelledby="promotion-catalog-title">
  <div class="po-section-head po-table-heading">
    <div>
      <h2 id="promotion-catalog-title">{{ __('Promotion packages') }}</h2>
      <p>{{ __('Organizers choose a published event and campaign dates, then pay once for the package.') }}</p>
    </div>
  </div>
  <div class="po-table po-catalog-table">
    <table>
      <thead><tr><th scope="col">{{ __('Package') }}</th><th scope="col">{{ __('Placement & duration') }}</th><th scope="col">{{ __('Price') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Usage') }}</th><th scope="col"><span class="sr-only">{{ __('Actions') }}</span></th></tr></thead>
      <tbody>
        @forelse ($plans as $package)
          @php
            $surface = \App\Models\TicaPromotionPlan::placementSurface($package->placement, $package->type);
            [$status, $tone] = match (true) {
                $package->archived_at !== null || $package->status === 'archived' => [__('Archived'), 'neutral'],
                $package->status === 'draft' => [__('Draft'), 'neutral'],
                $package->status !== 'published' || !$package->is_active => [__('Unpublished'), 'neutral'],
                $package->available_from?->isFuture() => [__('Scheduled'), 'scheduled'],
                $package->available_until?->isPast() => [__('Expired'), 'neutral'],
                default => [__('Published'), 'published'],
            };
          @endphp
          <tr>
            <th class="po-catalog-name" scope="row">{{ $package->name }}</th>
            <td class="po-catalog-placement">{{ $promotionSurfaces[$surface] ?? \Illuminate\Support\Str::headline($surface) }} · {{ trans_choice(':count day|:count days', $package->duration_days) }}</td>
            <td class="po-catalog-price">{{ $package->currency }} {{ number_format((float) $package->price, 2) }}</td>
            <td class="po-catalog-status"><span class="po-status-pill po-status-pill--{{ $tone }}">{{ $status }}</span></td>
            <td class="po-catalog-usage">{{ trans_choice(':count purchase|:count purchases', $package->purchases_count) }}</td>
            <td class="po-catalog-action"><a class="po-link" href="{{ route('admin.advertise.tica_promotions', ['section' => 'editor', 'plan' => $package->id]) }}" aria-label="{{ __('Edit :name', ['name' => $package->name]) }}">{{ __('Edit') }}</a></td>
          </tr>
        @empty
          <tr><td colspan="6" class="po-empty">{{ __('No promotion packages yet.') }}</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
</section>
