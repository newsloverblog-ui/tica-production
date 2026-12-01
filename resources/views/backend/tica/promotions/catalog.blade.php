<header class="po-header">
  <div>
    <h1>{{ __('Plans & pricing') }}</h1>
    <p>{{ __('Manage one-time packages that give an event more visibility.') }}</p>
  </div>
  <a class="po-button" href="{{ route('admin.advertise.tica_promotions', ['section' => 'analytics']) }}">{{ __('View analytics') }}</a>
</header>

<div class="po-note">
  <strong>{{ __('One-time promotions') }}</strong>
  <p>{{ __('Organizers choose a published event and campaign dates, then pay once for the package.') }}</p>
</div>

<section aria-labelledby="promotion-catalog-title">
  <div class="po-section-head">
    <div>
      <h2 id="promotion-catalog-title">{{ __('Promotion packages') }}</h2>
      <p>{{ __('Each package applies to one event.') }}</p>
    </div>
    <a class="po-button po-primary" href="{{ route('admin.advertise.tica_promotions', ['section' => 'editor']) }}">{{ __('Create promotion') }}</a>
  </div>
  <div class="po-box po-table">
    <table>
      <thead><tr><th scope="col">{{ __('Package') }}</th><th scope="col">{{ __('Placement & duration') }}</th><th scope="col">{{ __('Price') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Usage') }}</th><th scope="col"><span class="sr-only">{{ __('Actions') }}</span></th></tr></thead>
      <tbody>
        @forelse ($plans as $package)
          @php
            $surface = \App\Models\TicaPromotionPlan::placementSurface($package->placement, $package->type);
            $status = match (true) {
                $package->archived_at !== null || $package->status === 'archived' => __('Archived'),
                $package->status === 'draft' => __('Draft'),
                $package->status !== 'published' || !$package->is_active => __('Unpublished'),
                $package->available_from?->isFuture() => __('Scheduled'),
                $package->available_until?->isPast() => __('Expired'),
                default => __('Published'),
            };
          @endphp
          <tr>
            <th scope="row">{{ $package->name }}</th>
            <td>{{ $promotionSurfaces[$surface] ?? \Illuminate\Support\Str::headline($surface) }} · {{ trans_choice(':count day|:count days', $package->duration_days) }}</td>
            <td>{{ $package->currency }} {{ number_format((float) $package->price, 2) }}</td>
            <td class="po-status">{{ $status }}</td>
            <td>{{ trans_choice(':count purchase|:count purchases', $package->purchases_count) }}</td>
            <td><a class="po-link" href="{{ route('admin.advertise.tica_promotions', ['section' => 'editor', 'plan' => $package->id]) }}" aria-label="{{ __('Edit :name', ['name' => $package->name]) }}">{{ __('Edit') }}</a></td>
          </tr>
        @empty
          <tr><td colspan="6" class="po-empty">{{ __('No promotion packages yet.') }}</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
</section>
