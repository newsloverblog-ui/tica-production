@php
  $title = $plan ? __('Edit promotion package') : __('Create a promotion package');
  $currency = $plan?->currency ?? \App\Support\TicaCurrency::base();
  $publishLabel = match (true) {
      $plan?->available_until?->isPast() => __('Republish package'),
      $plan?->status === 'published' => __('Save published package'),
      default => __('Publish package'),
  };
  $selectedPlacements = array_filter((array) old('placements', $plan?->includedPlacements() ?? ['featured_event']), 'is_string');
  $placements = \App\Models\TicaPromotionPlan::placementLabels() + $placementOptions;
  foreach ($selectedPlacements as $placement) {
      $placements[$placement] ??= \App\Models\TicaPromotionPlan::placementLabel($placement);
  }
@endphp
<header class="po-header">
  <div>
    <a class="po-back" href="{{ route('admin.advertise.tica_promotions') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i>{{ __('Plans & pricing') }}</a>
    <h1>{{ $title }}</h1>
    <p>{{ __('Set the price, placement and duration. Organizers choose an event when buying.') }}</p>
  </div>
</header>
<form method="post" action="{{ $plan ? route('admin.advertise.tica_promotions.plan', $plan) : route('admin.advertise.tica_promotions.plan.store') }}" class="po-editor" data-package-editor data-currency="{{ $currency }}">
  @csrf
  <div class="po-editor-grid">
    <section class="po-box po-padded po-fields" aria-labelledby="po-details">
      <h2 id="po-details">{{ __('Package details') }}</h2>
      <label>{{ __('Package name') }}<input name="name" value="{{ old('name', $plan?->name) }}" required maxlength="100"></label>
      <label>{{ __('Organizer-facing description') }}<textarea name="description" maxlength="500" rows="2">{{ old('description', $plan?->description) }}</textarea></label>
      <div class="po-fields-row">
        <label>{{ __('One-time price (:currency)', ['currency' => $currency]) }}<input name="price" type="number" min="0" max="100000000" step="0.01" value="{{ old('price', $plan?->price) }}" required></label>
        <label>{{ __('Promotion duration (days)') }}<input name="duration_days" type="number" min="1" max="365" value="{{ old('duration_days', $plan?->duration_days ?? 7) }}" required></label>
      </div>
      <fieldset class="po-options">
        <legend>{{ __('Included placements') }}</legend>
        <div data-placement-options>
          @foreach ($placements as $option => $label)
            <label class="po-option">
              <input type="checkbox" name="placements[]" value="{{ $option }}" @checked(in_array($option, $selectedPlacements, true))>
              <span>{{ $label }}</span>
            </label>
          @endforeach
        </div>
        <label for="po-custom-placement" class="po-add-label">{{ __('Custom placement') }}</label>
        <div class="po-add-placement">
          <input id="po-custom-placement" type="text" maxlength="80" placeholder="{{ __('E.g. Newsletter feature') }}" aria-describedby="po-placement-help">
          <button class="po-button" type="button" data-add-placement>{{ __('Add option') }}</button>
        </div>
        <p id="po-placement-help">{{ __('Your team arranges custom placements after approval.') }}</p>
        <p class="po-placement-message" data-placement-message role="status"></p>
      </fieldset>
      <label>{{ __('Confirm with admin password') }}<input name="current_password" type="password" autocomplete="current-password" maxlength="255" required></label>
    </section>
    <aside class="po-preview-column">
      <h2 id="po-preview-title">{{ __('Organizer preview') }}</h2>
      <section class="po-box po-plan-card po-preview" aria-labelledby="po-preview-title">
        <h3 data-preview="name">{{ __('Package name') }}</h3>
        <div class="po-plan-price"><strong data-preview="price">{{ $currency }} 0.00</strong><small>{{ __('one-time, per event') }}</small></div>
        <p data-preview="description" hidden></p>
        <p class="po-plan-duration"><i class="far fa-calendar" aria-hidden="true"></i> <span data-preview="duration"></span></p>
        <ul class="po-plan-placements" data-preview="placements"></ul>
        <span class="po-button po-primary">{{ __('Choose plan') }}</span>
      </section>
    </aside>
  </div>
  <div class="po-editor-actions">
    <div>
      @if (!$plan || $plan->status !== 'published')
        <button class="po-button" name="status" value="draft" type="submit">{{ __('Save draft') }}</button>
      @endif
      @if ($plan)
        @if ($plan->status === 'published')
          <button class="po-button" name="status" value="unpublished" type="submit">{{ __('Unpublish') }}</button>
        @endif
        <button class="po-button" formaction="{{ route('admin.advertise.tica_promotions.plan.duplicate', $plan) }}" type="submit">{{ __('Duplicate') }}</button>
        @unless ($plan->archived_at)
          <button class="po-button" formaction="{{ route('admin.advertise.tica_promotions.plan.archive', $plan) }}" type="submit">{{ __('Archive') }}</button>
        @endunless
      @endif
    </div>
    <button class="po-button po-primary" name="status" value="published" type="submit">{{ $publishLabel }}</button>
  </div>
</form>
