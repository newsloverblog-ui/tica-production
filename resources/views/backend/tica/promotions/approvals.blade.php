<section id="promotion-approvals" class="po-approvals" aria-label="{{ __('Pending approvals') }}">
  @if ($reviews->isNotEmpty() || $pixels->isNotEmpty())
    <h2>{{ __('Pending approvals') }}</h2>
  @endif
  @foreach ($reviews as $review)
    @php
      $isCancellation = $review->status === 'cancellation_requested';
      $paid = $review->payment_status === 'paid' && $review->paid_at && $review->payment_transaction_id;
      $approvalReady = (float) $review->price <= 0 || $paid;
    @endphp
    <details class="po-box po-approval">
      <summary>
        <strong>{{ $review->event?->information?->title ?? $review->headline ?? __('Promotion request') }}</strong>
        <span>{{ $isCancellation ? __('Cancellation requested') : __('Placement requested') }}</span>
      </summary>
      <div class="po-fields">
        <p>{{ $review->organizer?->username }} · {{ data_get($review->metadata, 'plan_snapshot.name', $review->plan?->name) }} · {{ $review->starts_at?->format('j M') }} – {{ $review->ends_at?->format('j M Y') }}</p>
        <ul class="po-plan-placements">
          @foreach ($review->includedPlacements() as $surface)
            <li>{{ \App\Models\TicaPromotionPlan::placementLabel($surface) }}</li>
          @endforeach
        </ul>
        @if ($review->creative_path)
          <a class="po-link" href="{{ \App\Support\PublicImage::url('assets/admin/img/tica-promotions', $review->creative_path) }}" target="_blank" rel="noopener">{{ __('Open promotion artwork') }}</a>
        @endif
        @if ($review->body)<p>{{ $review->body }}</p>@endif
        @if (!$approvalReady && !$isCancellation)<p>{{ __('Waiting for organizer payment.') }}</p>@endif
        <form method="post" class="po-fields" action="{{ route('admin.advertise.tica_promotions.campaign', $review) }}">
          @csrf
          <div class="po-fields-row">
            <label>{{ __('Decision') }}<select name="decision" required>
              <option value="" selected disabled>{{ __('Choose an action') }}</option>
              @if ($isCancellation)
                <option value="cancel">{{ __('Confirm cancellation') }}</option>
                @if ($paid)<option value="refund">{{ __('Refund payment') }}</option>@endif
              @else
                @if ($approvalReady)<option value="approve">{{ __('Approve placement') }}</option>@endif
                <option value="request_changes">{{ __('Request changes') }}</option>
                <option value="reject">{{ __('Reject request') }}</option>
              @endif
            </select></label>
            <label>{{ __('Admin password') }}<input type="password" name="current_password" autocomplete="current-password" required></label>
          </div>
          <label>{{ __('Review note') }}<textarea name="admin_notes" maxlength="2000" rows="2"></textarea></label>
          <button class="po-button" type="submit">{{ __('Save decision') }}</button>
        </form>
      </div>
    </details>
  @endforeach
  {{ $reviews->links() }}
  @foreach ($pixels as $pixel)
    <details class="po-box po-approval">
      <summary><strong>{{ $pixel->label }}</strong><span>{{ __('Tracking approval') }} · {{ $pixel->organizer?->username }}</span></summary>
      <form method="post" class="po-fields" action="{{ route('admin.advertise.tica_promotions.pixel', $pixel) }}">
        @csrf
        <p>{{ strtoupper($pixel->provider) }} · {{ $pixel->pixel_identifier }}</p>
        <div class="po-fields-row">
          <label>{{ __('Decision') }}<select name="decision"><option value="approve">{{ __('Approve') }}</option><option value="reject">{{ __('Reject') }}</option></select></label>
          <label>{{ __('Admin password') }}<input type="password" name="current_password" autocomplete="current-password" required></label>
        </div>
        <label>{{ __('Review note') }}<textarea name="admin_notes" maxlength="2000" rows="2"></textarea></label>
        <button class="po-button" type="submit">{{ __('Save decision') }}</button>
      </form>
    </details>
  @endforeach
  {{ $pixels->links() }}
</section>
