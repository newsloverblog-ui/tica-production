@extends('backend.layout')

@section('content')
  <div class="page-header">
    <h4 class="page-title">{{ __('Payment Reconciliation') }}</h4>
    <ul class="breadcrumbs">
      <li class="nav-home"><a href="{{ route('admin.dashboard') }}"><i class="flaticon-home"></i></a></li>
      <li class="separator"><i class="flaticon-right-arrow"></i></li>
      <li class="nav-item"><a href="{{ route('admin.transcation') }}">{{ __('Transactions') }}</a></li>
      <li class="separator"><i class="flaticon-right-arrow"></i></li>
      <li class="nav-item"><a href="#">{{ __('Reconciliation') }}</a></li>
    </ul>
  </div>

  <div class="card">
    <div class="card-header"><div class="card-title">{{ __('Paystack disputes') }}</div></div>
    <div class="card-body">
      @if ($disputes === null)
        <p class="mb-0">{{ __('Dispute review will be available after the database update.') }}</p>
      @else
      <div class="table-responsive">
        <table class="table table-striped">
          <thead><tr><th>{{ __('Dispute') }}</th><th>{{ __('Booking') }}</th><th>{{ __('Status') }}</th><th>{{ __('Amount') }}</th><th>{{ __('Exception') }}</th><th>{{ __('Finance review') }}</th></tr></thead>
          <tbody>
            @forelse ($disputes as $dispute)
              <tr><td>{{ $dispute->provider_dispute_id }}</td><td>{{ $dispute->booking_id ?? '—' }}</td>
                <td>{{ ucfirst(str_replace('_', ' ', $dispute->status)) }}</td>
                <td>{{ $dispute->amount_minor === null ? '—' : $dispute->currency . ' ' . number_format(\App\Support\Money::fromMinor((int) $dispute->amount_minor), 2) }}</td>
                <td>{{ $dispute->exception ? ucfirst(str_replace('_', ' ', $dispute->exception)) : '—' }}</td>
                <td>
                  @if ($dispute->reviewed_at)
                    {{ __('Recorded') }}
                  @elseif ($dispute->status === 'charged_back')
                    <form method="post" action="{{ route('admin.payment_reconciliation.dispute.acknowledge', $dispute) }}">
                      @csrf
                      <label for="dispute-review-{{ $dispute->id }}">{{ __('Reconciliation record reference') }}</label>
                      <input class="form-control form-control-sm mb-1" id="dispute-review-{{ $dispute->id }}" name="review_reference" maxlength="100" required>
                      <button class="btn btn-sm btn-outline-primary" type="submit">{{ __('Record reviewed loss') }}</button>
                    </form>
                  @endif
                </td></tr>
            @empty
              <tr><td colspan="6">{{ __('No payment disputes recorded.') }}</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
      {{ $disputes->links() }}
      @endif
    </div>
  </div>

  <div class="card">
    <div class="card-header adm-card-head">
      <div class="adm-card-head__text">
        <div class="card-title">{{ __('Payment reconciliation runs') }}</div>
        <p class="adm-note">{{ __('Resolve every mismatch before finance close.') }}</p>
      </div>
      <div class="adm-actions">
        <a href="{{ route('admin.settlement_reconciliation.index') }}" class="btn btn-sm btn-outline-secondary">{{ __('Bank settlements') }}</a>
        <a href="{{ route('admin.reconciliation_exports.index') }}" class="btn btn-sm btn-outline-secondary">{{ __('Export history') }}</a>
      </div>
    </div>
    <div class="adm-toolbar">
      <form method="get" class="adm-toolbar__filters">
        <label class="sr-only" for="payment-run-gateway">{{ __('Gateway') }}</label>
        <select id="payment-run-gateway" name="gateway" class="form-control">
          <option value="">{{ __('All gateways') }}</option>
          @foreach (['paystack' => 'Paystack', 'flutterwave' => 'Flutterwave'] as $value => $label)
            <option value="{{ $value }}" @selected(request('gateway') === $value)>{{ __($label) }}</option>
          @endforeach
        </select>
        <label class="sr-only" for="payment-run-date">{{ __('Run date') }}</label>
        <input id="payment-run-date" type="date" name="date" value="{{ request('date') }}" class="form-control">
        <label class="sr-only" for="payment-run-status">{{ __('Status') }}</label>
        <select id="payment-run-status" name="status" class="form-control">
          <option value="">{{ __('All statuses') }}</option>
          @foreach (['matched', 'mismatched', 'failed', 'running'] as $status)
            <option value="{{ $status }}" @selected(request('status') === $status)>{{ __(ucfirst($status)) }}</option>
          @endforeach
        </select>
        <button class="btn btn-primary" type="submit">{{ __('Filter') }}</button>
      </form>
      <form method="post" action="{{ route('admin.payment_reconciliation.export') }}" class="adm-toolbar__export">
        @csrf
        <input type="hidden" name="gateway" value="{{ request('gateway') }}">
        <input type="hidden" name="date" value="{{ request('date') }}">
        <input type="hidden" name="status" value="{{ request('status') }}">
        <label for="payment-run-export-format">{{ __('Export current results') }}</label>
        <select id="payment-run-export-format" name="format" class="form-control" required>
          <option value="csv">CSV</option><option value="xlsx">XLSX</option>
        </select>
        <button class="btn btn-outline-primary" type="submit">{{ __('Queue private export') }}</button>
      </form>
    </div>
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-striped mt-3">
          <thead><tr>
            <th>{{ __('Date') }}</th><th>{{ __('Status') }}</th><th>{{ __('Gateway') }}</th>
            <th>{{ __('Gateway rows') }}</th><th>{{ __('Local rows') }}</th>
            <th>{{ __('Matched') }}</th><th>{{ __('Mismatched') }}</th><th>{{ __('Completed') }}</th><th></th>
          </tr></thead>
          <tbody>
            @forelse ($runs as $run)
              <tr>
                <td>{{ $run->reconciliation_date->format('Y-m-d') }}</td>
                <td><span class="badge badge-{{ $run->status === 'matched' ? 'success' : ($run->status === 'failed' ? 'danger' : 'warning') }}">{{ __(ucfirst($run->status)) }}</span></td>
                <td>{{ ucfirst($run->gateway) }}</td><td>{{ $run->gateway_count }}</td><td>{{ $run->local_count }}</td>
                <td>{{ $run->matched_count }}</td><td class="{{ $run->mismatch_count ? 'text-danger font-weight-bold' : '' }}">{{ $run->mismatch_count }}</td>
                <td>{{ optional($run->completed_at)->format('Y-m-d H:i:s') ?: '—' }}</td>
                <td><a class="btn btn-sm btn-secondary" href="{{ route('admin.payment_reconciliation.show', $run) }}">{{ __('Review') }}</a></td>
              </tr>
              @if ($run->last_error)
                <tr><td colspan="9" class="text-danger"><strong>{{ __('Error:') }}</strong> {{ $run->last_error }}</td></tr>
              @endif
            @empty
              <tr><td colspan="9" class="text-center">{{ __('No reconciliation runs found.') }}</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
      {{ $runs->links() }}
    </div>
  </div>
@endsection
