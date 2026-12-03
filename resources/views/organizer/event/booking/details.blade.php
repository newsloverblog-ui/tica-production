@extends('organizer.layout')

@section('page-title', __('Booking details'))

@section('style')
  <link rel="stylesheet" href="{{ asset('assets/tica-ui/css/organizer-booking.css') }}?v={{ tica_asset_version('assets/tica-ui/css/organizer-booking.css') }}">
@endsection

@section('content')
  @php
    $event = $booking->evnt;
    $eventStart = $booking->event_date
        ? rescue(fn () => \Carbon\Carbon::parse($booking->event_date), null, false)
        : null;
    $schedule = $event;
    if ($event?->date_type !== 'single') {
        $schedule = $event && $eventStart
            ? $event->dates()->whereDate('start_date', $eventStart)
                ->where('start_time', $eventStart->format('H:i'))->first()
            : null;
    }
    $eventEnd = $schedule?->end_date
        ? \Carbon\Carbon::parse($schedule->end_date . ' ' . $schedule->end_time)->translatedFormat('D, M j, Y · g:i A')
        : null;

    $currency = $booking->currencySymbol ?: $booking->currencyText;
    $currencyPosition = $booking->currencySymbol ? $booking->currencySymbolPosition : $booking->currencyTextPosition;
    $currencySpace = $booking->currencySymbol ? '' : ' ';
    $money = static function ($value) use ($currency, $currencyPosition, $currencySpace) {
        if ($value === null) return '—';

        $amount = number_format((float) $value, (float) $value === (float) (int) $value ? 0 : 2);
        return trim($currencyPosition === 'right' ? $amount . $currencySpace . $currency : $currency . $currencySpace . $amount);
    };
    $customerTotal = $booking->price === null ? null : $booking->price + $booking->tax;
    $organizerTotal = $booking->price === null ? null : $booking->price - $booking->commission;
    [$paymentLabel, $paymentTone] = match ((string) $booking->paymentStatus) {
        'completed', '1' => [__('Completed'), 'blue'],
        'free' => [__('Free'), 'blue'],
        'pending' => [__('Pending'), 'amber'],
        'rejected' => [__('Rejected'), 'red'],
        default => [__('Unknown'), 'neutral'],
    };
    $ticketCount = $booking->ticketUnits->count();
    $checkedIn = $booking->ticketUnits->where('status', 'checked_in')->count();
    $checkInLabel = $ticketCount
        ? __(':checked of :total checked in', ['checked' => $checkedIn, 'total' => $ticketCount])
        : ((int) $booking->scan_status === 1 ? __('Already scanned') : __('Not scanned'));
    $hasActiveTicket = $booking->ticketUnits->isEmpty() || $booking->ticketUnits->contains('status', 'issued');
    $canResendTickets = in_array((string) $booking->paymentStatus, ['completed', 'free', '1'], true)
        && $booking->refund_status !== 'refunded'
        && $hasActiveTicket
        && !in_array($event?->lifecycle_status, ['cancelled', 'cancellation_pending'], true);
    $lastDelivery = $booking->ticketDeliveryRequests->first();
    $variations = json_decode($booking->variation ?? '[]', true) ?: [];
    $buyerDetails = array_filter([
        'Name' => trim($booking->fname . ' ' . $booking->lname),
        'Email' => $booking->email,
        'Phone' => $booking->phone,
        'Address' => $booking->address,
        'City' => $booking->city,
        'State' => $booking->state,
        'Country' => $booking->country,
    ], static fn ($value) => trim((string) $value) !== '' && trim((string) $value) !== '-');
  @endphp

  <div class="order-detail">
    <a class="order-detail__back" href="{{ route('organizer.event.booking') }}">
      <i class="fas fa-arrow-left" aria-hidden="true"></i> {{ __('Orders and attendees') }}
    </a>

    <header class="order-detail__heading">
      <div>
        <h1>{{ __('Booking details') }}</h1>
        <p class="order-detail__meta">
          <strong>{{ $booking->order_reference }}</strong>
          <span>{{ __('Booked :date', ['date' => FullDateTime($booking->created_at)]) }}</span>
        </p>
      </div>
      @if ($canResendTickets || $lastDelivery)
        <div class="order-detail__actions">
          @if ($canResendTickets)
            <form method="post" action="{{ route('organizer.event_booking.resend-tickets', $booking->id) }}">
              @csrf
              <button class="order-detail__primary" type="submit">
                <i class="far fa-envelope" aria-hidden="true"></i> {{ __('Resend tickets') }}
              </button>
            </form>
          @endif
          @if ($lastDelivery)
            <p class="order-detail__delivery">{{ __('Last resend') }} · {{ __(ucfirst($lastDelivery->status)) }} · {{ $lastDelivery->created_at->diffForHumans() }}</p>
          @endif
        </div>
      @endif
    </header>

    <dl class="order-detail__summary">
      <div>
        <dt>{{ __('Customer total') }}</dt>
        <dd>{{ $money($customerTotal) }}</dd>
      </div>
      <div>
        <dt>{{ __('Organizer proceeds') }}</dt>
        <dd>{{ $money($organizerTotal) }}</dd>
      </div>
      <div>
        <dt>{{ __('Payment status') }}</dt>
        <dd><span class="order-detail__status" data-tone="{{ $paymentTone }}">{{ $paymentLabel }}</span></dd>
      </div>
      <div>
        <dt>{{ __('Check-in') }}</dt>
        <dd class="order-detail__check-in">{{ $checkInLabel }}</dd>
      </div>
    </dl>

    <div class="order-detail__grid">
      <section class="order-detail__card" aria-labelledby="order-payment-title">
        <h2 id="order-payment-title">{{ __('Payment breakdown') }}</h2>
        <dl class="order-detail__rows order-detail__rows--amounts">
          <div><dt>{{ __('Early bird discount') }}</dt><dd>{{ $booking->early_bird_discount > 0 ? '−' : '' }}{{ $money($booking->early_bird_discount) }}</dd></div>
          <div><dt>{{ __('Coupon discount') }}</dt><dd>{{ $booking->discount > 0 ? '−' : '' }}{{ $money($booking->discount) }}</dd></div>
          <div><dt>{{ __('Buyer-paid booking fee') }}</dt><dd>{{ $money($booking->tax) }}</dd></div>
          <div><dt>{{ __('Organizer-paid booking fee') }}</dt><dd>{{ $money($booking->commission) }}</dd></div>
          <div><dt>{{ __('Payment method') }}</dt><dd>{{ $booking->paymentMethod ?: '—' }}</dd></div>
        </dl>
      </section>

      <section class="order-detail__card" aria-labelledby="order-buyer-title">
        <h2 id="order-buyer-title">{{ __('Billing details') }}</h2>
        @if ($buyerDetails)
          <dl class="order-detail__rows">
            @foreach ($buyerDetails as $label => $value)
              <div><dt>{{ __($label) }}</dt><dd>{{ $value }}</dd></div>
            @endforeach
          </dl>
        @else
          <p class="order-detail__meta">{{ __('No billing details on file.') }}</p>
        @endif
      </section>

      <section class="order-detail__card" aria-labelledby="order-event-title">
        <h2 id="order-event-title">{{ __('Event details') }}</h2>
        @if ($eventContent)
          <a class="order-detail__event" href="{{ route('event.details', ['slug' => $eventContent->slug, 'id' => $eventContent->event_id]) }}" target="_blank" rel="noopener">
            {{ $eventContent->title }} <i class="fas fa-external-link-alt" aria-hidden="true"></i>
          </a>
        @endif
        <dl class="order-detail__rows">
          <div><dt>{{ __('Starts') }}</dt><dd>{{ $eventStart?->translatedFormat('D, M j, Y · g:i A') ?? ($booking->event_date ?: '—') }}</dd></div>
          @if ($eventEnd)
            <div><dt>{{ __('Ends') }}</dt><dd>{{ $eventEnd }}</dd></div>
          @endif
          @if ($schedule?->duration)
            <div><dt>{{ __('Duration') }}</dt><dd>{{ $schedule->duration }}</dd></div>
          @endif
          <div><dt>{{ __('Booking ID') }}</dt><dd class="order-detail__reference">{{ $booking->booking_id }}</dd></div>
        </dl>
      </section>

      <section class="order-detail__card" aria-labelledby="order-items-title">
        <h2 id="order-items-title">{{ __('Tickets ordered') }}</h2>
        @if ($variations)
          <table class="order-detail__items">
            <thead>
              <tr><th scope="col">{{ __('Ticket') }}</th><th scope="col">{{ __('Qty') }}</th><th scope="col">{{ __('Unit price') }}</th></tr>
            </thead>
            <tbody>
              @foreach ($variations as $variation)
                @php
                  $ticketId = $variation['ticket_id'] ?? null;
                  $ticket = \App\Models\Event\Ticket::find($ticketId);
                  $ticketContent = $ticket?->pricing_type === 'variation'
                      ? \App\Models\Event\TicketContent::where('ticket_id', $ticketId)->where('language_id', $defaultLang->id)->first()
                      : null;
                  $quantity = (int) ($variation['qty'] ?? 0);
                  $unitPrice = $variation['price'] ?? null;
                  $unitDiscount = $quantity > 0 ? ($variation['early_bird_dicount'] ?? 0) / $quantity : 0;
                @endphp
                <tr>
                  <td>
                    @if ($ticketContent)
                      <small>{{ $ticketContent->title }}</small>
                    @endif
                    {{ $variation['name'] ?? $ticket?->title ?? __('Ticket') }}
                  </td>
                  <td>{{ $quantity }}</td>
                  <td>
                    {{ $money($unitPrice === null ? null : max(0, $unitPrice - $unitDiscount)) }}
                    @if ($unitDiscount > 0)
                      <small><del>{{ $money($unitPrice) }}</del></small>
                    @endif
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        @else
          <dl class="order-detail__rows">
            <div><dt>{{ __('Quantity') }}</dt><dd>{{ $booking->quantity ?? '—' }}</dd></div>
          </dl>
        @endif
      </section>
    </div>

    @if ($booking->ticketUnits->isNotEmpty())
      <section class="order-detail__card" aria-labelledby="order-admissions-title">
        <h2 id="order-admissions-title">{{ __('Admission tickets') }}</h2>
        <ul class="order-detail__admissions">
          @foreach ($booking->ticketUnits as $ticketUnit)
            @php $lastActivity = $ticketUnit->events->last(); @endphp
            <li>
              <div>
                <small>{{ __('Ticket :number', ['number' => $ticketUnit->sequence]) }}</small>
                <strong>{{ $ticketUnit->holder_name ?: $booking->fname . ' ' . $booking->lname }}</strong>
                <small>{{ $ticketUnit->holder_email ?: $booking->email }}</small>
              </div>
              <div>
                <span class="order-detail__status" data-tone="{{ $ticketUnit->status === 'issued' ? 'blue' : 'neutral' }}">
                  {{ __(ucfirst(str_replace('_', ' ', $ticketUnit->status))) }}
                </span>
                @if ($lastActivity)
                  <small>{{ __(ucfirst($lastActivity->action)) }} · {{ $lastActivity->created_at->translatedFormat('M j, Y g:i A') }}</small>
                @elseif ($ticketUnit->checked_in_at)
                  <small>{{ __('Checked in') }} · {{ $ticketUnit->checked_in_at->translatedFormat('M j, Y g:i A') }}</small>
                @endif
              </div>
              @if ($ticketUnit->status === 'issued')
                <div class="order-detail__ticket-actions">
                  <details>
                    <summary class="order-detail__control">{{ __('Replace QR') }}</summary>
                    <form method="post" action="{{ route('organizer.event_booking.ticket.reissue', $ticketUnit->id) }}" class="mt-2">
                      @csrf
                      <input class="form-control mb-2" name="reason" aria-label="{{ __('Reason') }}" required maxlength="500" placeholder="{{ __('Reason') }}">
                      <button class="btn btn-sm btn-warning" type="submit">{{ __('Reissue') }}</button>
                    </form>
                  </details>
                  <details>
                    <summary class="order-detail__control">{{ __('Revoke ticket') }}</summary>
                    <form method="post" action="{{ route('organizer.event_booking.ticket.revoke', $ticketUnit->id) }}" class="mt-2">
                      @csrf
                      <input class="form-control mb-2" name="reason" aria-label="{{ __('Revocation reason') }}" required maxlength="500" placeholder="{{ __('Revocation reason') }}">
                      <button class="btn btn-sm btn-danger" type="submit">{{ __('Revoke') }}</button>
                    </form>
                  </details>
                </div>
              @endif
            </li>
          @endforeach
        </ul>
      </section>
    @endif

    @if ($paymentIntent || $refundHistory->isNotEmpty())
      <section class="order-detail__card" aria-labelledby="order-refunds-title">
        <h2 id="order-refunds-title">{{ __('Refund request') }}</h2>
          <div class="order-detail__refunds">
            <p class="text-muted">
              {{ __('Request a full or partial refund for finance review. Approval only queues a controlled provider request; booking balances and tickets change only after the provider confirms success.') }}
            </p>

            @if ($refundDisputes->isNotEmpty())
              <div class="order-detail__scroll mb-4" role="region" aria-labelledby="order-refunds-title" tabindex="0">
                <table class="order-detail__items">
                  <thead>
                    <tr>
                      <th>{{ __('Dispute case') }}</th>
                      <th>{{ __('Amount') }}</th>
                      <th>{{ __('Status') }}</th>
                      <th>{{ __('Finance resolution') }}</th>
                    </tr>
                  </thead>
                  <tbody>
                    @foreach ($refundDisputes as $dispute)
                      <tr>
                        <td><code>{{ $dispute->public_id }}</code><br><small>{{ __(ucwords(str_replace('_', ' ', $dispute->category))) }}</small></td>
                        <td>{{ number_format((float) $dispute->requested_amount, 2) }} {{ $dispute->currency }}</td>
                        <td><span class="badge badge-{{ $dispute->status === 'refund_queued' ? 'success' : ($dispute->status === 'rejected' ? 'danger' : 'warning') }}">{{ __(ucwords(str_replace('_', ' ', $dispute->status))) }}</span></td>
                        <td>{{ $dispute->resolution ?: __('Awaiting finance review') }}</td>
                      </tr>
                    @endforeach
                  </tbody>
                </table>
              </div>
            @endif

            @if ($refundHistory->isNotEmpty())
              <div class="order-detail__scroll mb-4" role="region" aria-labelledby="order-refunds-title" tabindex="0">
                <table class="order-detail__items">
                  <thead>
                    <tr>
                      <th>{{ __('Reference') }}</th>
                      <th>{{ __('Amount') }}</th>
                      <th>{{ __('Status') }}</th>
                      <th>{{ __('Requested') }}</th>
                      <th>{{ __('Review note') }}</th>
                    </tr>
                  </thead>
                  <tbody>
                    @foreach ($refundHistory as $refund)
                      <tr>
                        <td><code>{{ $refund->public_id }}</code></td>
                        <td>{{ number_format((float) $refund->amount, 2) }} {{ $refund->currency }}</td>
                        <td>
                          <span class="badge badge-{{ $refund->status === 'processed' ? 'success' : (in_array($refund->status, ['failed', 'rejected']) ? 'danger' : 'warning') }}">
                            {{ __(ucwords(str_replace('_', ' ', $refund->status))) }}
                          </span>
                        </td>
                        <td>{{ optional($refund->requested_at)->translatedFormat('M d, Y h:i a') }}</td>
                        <td>{{ $refund->rejection_reason ?: '-' }}</td>
                      </tr>
                    @endforeach
                  </tbody>
                </table>
              </div>
            @endif

            @php
              $hasActiveRefund = $refundHistory->contains(fn ($refund) => in_array($refund->status, ['approval_pending', 'requested', 'submitting', 'verification_required', 'pending', 'processing', 'needs_attention']));
              $hasActiveDispute = $refundDisputes->contains(fn ($dispute) => in_array($dispute->status, ['open', 'under_review']));
            @endphp
            @if ($paymentIntent && $remainingRefund > 0 && $hasCheckedInTickets && !$hasActiveRefund && !$hasActiveDispute)
              <div class="alert alert-warning">
                {{ __('One or more admissions have already checked in. A normal refund is blocked; submit a documented exception for finance review instead.') }}
              </div>
              <form method="post" action="{{ route('organizer.refund_disputes.store') }}" class="row">
                @csrf
                <input type="hidden" name="payment_intent_id" value="{{ $paymentIntent->id }}">
                <div class="form-group col-lg-4">
                  <label for="dispute-amount">{{ __('Requested amount') }} ({{ $paymentIntent->currency }})</label>
                  <input class="form-control" id="dispute-amount" type="number" name="requested_amount" min="0.01" step="0.01"
                    max="{{ number_format($remainingRefund, 2, '.', '') }}"
                    value="{{ number_format($remainingRefund, 2, '.', '') }}" required>
                </div>
                <div class="form-group col-lg-4">
                  <label for="dispute-category">{{ __('Exception category') }}</label>
                  <select class="form-control" id="dispute-category" name="category" required>
                    <option value="">{{ __('Select a category') }}</option>
                    @foreach (\App\Models\PaymentRefundDispute::CATEGORIES as $category)
                      <option value="{{ $category }}" @selected(old('category') === $category)>{{ __(ucwords(str_replace('_', ' ', $category))) }}</option>
                    @endforeach
                  </select>
                </div>
                <div class="form-group col-lg-12">
                  <label for="dispute-summary">{{ __('Evidence summary') }}</label>
                  <textarea class="form-control" id="dispute-summary" name="description" rows="4" minlength="20" maxlength="2000" required>{{ old('description') }}</textarea>
                  <small class="form-text text-muted">{{ __('Describe why a refund is justified despite recorded admission. Do not include card details, passwords, identity documents, or other unnecessary sensitive data.') }}</small>
                </div>
                <div class="col-lg-12">
                  <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" name="confirm_dispute" value="1" id="confirm-refund-dispute" required>
                    <label class="form-check-label" for="confirm-refund-dispute">{{ __('I confirm this exception is accurate and understand finance will review the immutable check-in record.') }}</label>
                  </div>
                  <button type="submit" class="btn btn-outline-secondary">{{ __('Open refund dispute') }}</button>
                </div>
              </form>
            @elseif ($paymentIntent && $remainingRefund > 0 && !$hasCheckedInTickets && !$hasActiveRefund)
              <form method="post" action="{{ route('organizer.refunds.store') }}" class="row">
                @csrf
                <input type="hidden" name="payment_intent_id" value="{{ $paymentIntent->id }}">
                <div class="form-group col-lg-4">
                  <label for="refund-amount">{{ __('Refund amount') }} ({{ $paymentIntent->currency }})</label>
                  <input class="form-control" id="refund-amount" type="number" name="amount" min="0.01" step="0.01"
                    max="{{ number_format($remainingRefund, 2, '.', '') }}"
                    value="{{ number_format($remainingRefund, 2, '.', '') }}" required>
                  <small class="form-text text-muted">
                    {{ __('Maximum available:') }} {{ number_format($remainingRefund, 2) }} {{ $paymentIntent->currency }}
                  </small>
                </div>
                <div class="form-group col-lg-8">
                  <label for="refund-reason">{{ __('Reason and supporting note') }}</label>
                  <textarea class="form-control" id="refund-reason" name="reason" rows="3" minlength="10" maxlength="1000" required>{{ old('reason') }}</textarea>
                </div>
                <div class="col-lg-12">
                  <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" name="confirm_refund_request" value="1"
                      id="confirm-refund-request" required>
                    <label class="form-check-label" for="confirm-refund-request">
                      {{ __('I confirm this request is for the correct booking and understand finance must approve it before submission.') }}
                    </label>
                  </div>
                  <button type="submit" class="btn btn-outline-secondary">{{ __('Submit refund request') }}</button>
                </div>
              </form>
            @elseif ($paymentIntent && $remainingRefund <= 0)
              <div class="alert alert-info mb-0">{{ __('No refundable balance remains for this payment.') }}</div>
            @endif
          </div>
      </section>
    @endif

  </div>
@endsection
