<header class="po-header">
  <div>
    <h1>{{ __('Plans & pricing') }}</h1>
    <p>{{ __('Manage one-time promotion packages for organizers.') }}</p>
  </div>
  <a class="po-button po-primary" href="{{ route('admin.advertise.tica_promotions', ['section' => 'editor']) }}"><i class="fas fa-plus" aria-hidden="true"></i>{{ __('Create promotion') }}</a>
</header>

@include('backend.tica.promotions.analytics')

<section class="po-catalog" aria-labelledby="promotion-catalog-title">
  <h2 id="promotion-catalog-title">{{ __('Promotion packages') }}</h2>
  @if ($plans->isEmpty())
    <p class="po-box po-empty">{{ __('No promotion packages yet.') }}</p>
  @else
    <div class="po-plan-grid">
      @foreach ($plans as $package)
        @php
          [$status, $tone] = match (true) {
              $package->archived_at !== null || $package->status === 'archived' => [__('Archived'), 'neutral'],
              $package->status === 'draft' => [__('Draft'), 'neutral'],
              $package->status !== 'published' || !$package->is_active => [__('Unpublished'), 'neutral'],
              $package->available_from?->isFuture() => [__('Scheduled'), 'scheduled'],
              $package->available_until?->isPast() => [__('Expired'), 'neutral'],
              default => [__('Published'), 'published'],
          };
        @endphp
        <article class="po-box po-plan-card">
          <div class="po-plan-heading">
            <h3>{{ $package->name }}</h3>
            <span class="po-status-pill po-status-pill--{{ $tone }}">{{ $status }}</span>
          </div>
          @if ($package->description)<p>{{ $package->description }}</p>@endif
          <div class="po-plan-price">
            <strong><span>{{ $package->currency }}</span> {{ number_format((float) $package->price, 2) }}</strong>
            <small>{{ __('One-time, per event') }}</small>
          </div>
          <div class="po-plan-inclusions">
            <p class="po-plan-duration"><i class="far fa-calendar" aria-hidden="true"></i>{{ trans_choice(':count day|:count days', $package->duration_days) }}</p>
            <ul class="po-plan-placements" role="list">
              @foreach ($package->includedPlacements() as $surface)
                <li><i class="fas fa-check" aria-hidden="true"></i>{{ \App\Models\TicaPromotionPlan::placementLabel($surface) }}</li>
              @endforeach
            </ul>
          </div>
          <footer class="po-plan-footer">
            <span>{{ trans_choice(':count paid purchase|:count paid purchases', $package->purchases_count) }}</span>
            <a class="po-button" href="{{ route('admin.advertise.tica_promotions', ['section' => 'editor', 'plan' => $package->id]) }}" aria-label="{{ __('Edit :name', ['name' => $package->name]) }}">{{ __('Edit plan') }}</a>
          </footer>
        </article>
      @endforeach
    </div>
  @endif
</section>
