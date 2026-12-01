@php
  $title = $plan ? __('Edit promotion package') : __('Create a promotion package');
  $currency = $plan?->currency ?? \App\Support\TicaCurrency::base();
  $placements = \App\Models\TicaPromotionPlan::PLACEMENT_TYPES;
  $type = old('type', $plan?->type ?: 'featured_event');
  if (!isset($placements[$type])) {
      $placements[$type] = $plan?->placement ?? $type;
  }
  $advancedFields = ['benefits', 'priority', 'capacity', 'max_concurrent', 'available_from', 'available_until', 'rotation_interval_seconds', 'display_seconds'];
@endphp
<header class="po-header">
  <div><h1>{{ $title }}</h1><p>{{ __('Set the price, placement and duration. Organizers choose an event when buying.') }}</p></div>
</header>
<nav class="po-breadcrumb" aria-label="{{ __('Breadcrumb') }}">
  <a href="{{ route('admin.advertise.tica_promotions') }}">{{ __('Plans & pricing') }}</a><span aria-hidden="true">/</span><span aria-current="page">{{ $plan ? $plan->name : __('New package') }}</span>
</nav>
<form method="post" action="{{ $plan ? route('admin.advertise.tica_promotions.plan', $plan) : route('admin.advertise.tica_promotions.plan.store') }}" class="po-editor" data-package-editor data-currency="{{ $currency }}">
  @csrf
  <input type="hidden" name="is_active" value="1">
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
        <legend>{{ __('Included placement') }}</legend>
        @foreach ($placements as $option => $surface)
          <label class="po-option">
            <input type="radio" name="type" value="{{ $option }}" data-placement-label="{{ $promotionSurfaces[$surface] ?? \Illuminate\Support\Str::headline($surface) }}" @checked($type === $option) required>
            <span>{{ $promotionSurfaces[$surface] ?? \Illuminate\Support\Str::headline($surface) }}</span>
          </label>
        @endforeach
      </fieldset>
      <div>
        <h3>{{ __('Availability') }}</h3>
        <p>{{ __('Organizers can purchase published packages for a published event.') }}</p>
      </div>
      <details class="po-advanced" @if ($errors->hasAny($advancedFields)) open @endif>
        <summary>{{ __('Package settings') }}</summary>
        <div class="po-fields">
          <label>{{ __('Benefits (one per line)') }}<textarea name="benefits" maxlength="2000" rows="3">{{ old('benefits', implode("\n", $plan?->benefits ?? [])) }}</textarea></label>
          <div class="po-fields-row">
            <label>{{ __('Available from') }}<input name="available_from" type="datetime-local" value="{{ old('available_from', $plan?->available_from?->format('Y-m-d\TH:i')) }}"></label>
            <label>{{ __('Available until') }}<input name="available_until" type="datetime-local" value="{{ old('available_until', $plan?->available_until?->format('Y-m-d\TH:i')) }}"></label>
            <label>{{ __('Capacity') }}<input name="capacity" type="number" min="1" max="10000" value="{{ old('capacity', $plan?->capacity) }}"></label>
            <label>{{ __('Maximum concurrent campaigns') }}<input name="max_concurrent" type="number" min="1" max="10000" value="{{ old('max_concurrent', $plan?->max_concurrent) }}"></label>
            <label>{{ __('Priority') }}<input name="priority" type="number" min="1" max="1000" value="{{ old('priority', $plan?->priority ?? 100) }}" required></label>
            <label>{{ __('Rotation interval (seconds)') }}<input name="rotation_interval_seconds" type="number" min="10" max="86400" value="{{ old('rotation_interval_seconds', data_get($plan?->settings, 'rotation_interval_seconds', 30)) }}"></label>
            <label>{{ __('Display duration (seconds)') }}<input name="display_seconds" type="number" min="3" max="3600" value="{{ old('display_seconds', data_get($plan?->settings, 'display_seconds', 8)) }}"></label>
          </div>
          <input type="hidden" name="approval_required" value="0">
          <label class="po-checkbox"><input name="approval_required" type="checkbox" value="1" @checked(old('approval_required', $plan?->approval_required ?? true))>{{ __('Require admin approval before a campaign goes live') }}</label>
        </div>
      </details>
      <label>{{ __('Confirm with admin password') }}<input name="current_password" type="password" autocomplete="current-password" maxlength="255" required></label>
    </section>
    <aside class="po-preview-column">
      <section class="po-box po-padded po-preview" aria-labelledby="po-preview-title">
        <h2 id="po-preview-title">{{ __('Organizer preview') }}</h2>
        <span class="po-tag">{{ __('One-time promotion') }}</span>
        <h3 data-preview="name">{{ __('Package name') }}</h3>
        <strong data-preview="price">{{ $currency }} 0.00</strong>
        <p>{{ __('Per event') }}</p>
        <p data-preview="description"></p>
        <p data-preview="placement"></p>
        <span class="po-button po-primary">{{ __('Choose plan') }}</span>
      </section>
      <section class="po-note" aria-labelledby="po-publish-title">
        <h2 id="po-publish-title">{{ __('What happens after publishing?') }}</h2>
        <ol>
          <li>{{ __('The package appears on the organizer’s Promote page during its availability window.') }}</li>
          <li>{{ __('The organizer chooses an event and dates, then pays once.') }}</li>
          <li>{{ __('The campaign runs on the scheduled dates after payment and any required approval.') }}</li>
        </ol>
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
    <button class="po-button po-primary" name="status" value="published" type="submit">{{ $plan?->status === 'published' ? __('Save published package') : __('Publish package') }}</button>
  </div>
</form>
