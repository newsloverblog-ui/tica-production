@extends('backend.layout')

@section('content')
  <div class="page-header">
    <h4 class="page-title">{{ __('Bank Settlement Reconciliation') }}</h4>
    <ul class="breadcrumbs">
      <li class="nav-home"><a href="{{ route('admin.dashboard') }}"><i class="flaticon-home"></i></a></li>
      <li class="separator"><i class="flaticon-right-arrow"></i></li>
      <li class="nav-item"><a href="{{ route('admin.payment_reconciliation.index') }}">{{ __('Payment Reconciliation') }}</a></li>
      <li class="separator"><i class="flaticon-right-arrow"></i></li>
      <li class="nav-item"><a href="#">{{ __('Settlements') }}</a></li>
    </ul>
  </div>

  <div class="card">
    <div class="card-header adm-card-head">
      <div class="adm-card-head__text"><div class="card-title">{{ __('Paystack bank settlements') }}</div><p class="adm-note">{{ __('Review mismatches before confirming a bank payout.') }}</p></div>
      <div class="adm-actions"><a href="{{ route('admin.reconciliation_exports.index') }}" class="btn btn-sm btn-outline-secondary">{{ __('Export history') }}</a></div>
    </div>
    <div class="adm-toolbar">
      <form method="get" class="adm-toolbar__filters">
        <label class="sr-only" for="settlement-date">{{ __('Settlement date') }}</label>
        <input id="settlement-date" type="date" name="date" value="{{ request('date') }}" class="form-control">
        <label class="sr-only" for="settlement-status">{{ __('Result') }}</label>
        <select id="settlement-status" name="status" class="form-control">
          <option value="">{{ __('All results') }}</option>
          @foreach (['matched', 'mismatched', 'failed', 'pending'] as $status)
            <option value="{{ $status }}" @selected(request('status') === $status)>{{ __(ucfirst($status)) }}</option>
          @endforeach
        </select>
        <button class="btn btn-primary">{{ __('Filter') }}</button>
      </form>
      <form method="post" action="{{ route('admin.settlement_reconciliation.export') }}" class="adm-toolbar__export">
        @csrf
        <input type="hidden" name="date" value="{{ request('date') }}">
        <input type="hidden" name="status" value="{{ request('status') }}">
        <label for="settlement-export-format">{{ __('Export current results') }}</label>
        <select id="settlement-export-format" name="format" class="form-control" required>
          <option value="csv">CSV</option><option value="xlsx">XLSX</option>
        </select>
        <button class="btn btn-outline-primary" type="submit">{{ __('Queue private export') }}</button>
      </form>
    </div>
    <div class="card-body">
      <div class="table-responsive"><table class="table table-striped">
        <thead><tr><th>{{ __('Settlement') }}</th><th>{{ __('Date') }}</th><th>{{ __('Gateway status') }}</th><th>{{ __('Result') }}</th><th>{{ __('Processed') }}</th><th>{{ __('Fees') }}</th><th>{{ __('Effective') }}</th><th>{{ __('Transactions') }}</th><th>{{ __('Mismatches') }}</th><th></th></tr></thead>
        <tbody>
          @forelse ($settlements as $settlement)
            <tr>
              <td><code>{{ $settlement->gateway_settlement_id }}</code></td>
              <td>{{ optional($settlement->settlement_date)->format('Y-m-d') ?: '—' }}</td>
              <td>{{ ucfirst($settlement->status) }}</td>
              <td><span class="badge badge-{{ $settlement->reconciliation_status === 'matched' ? 'success' : ($settlement->reconciliation_status === 'failed' ? 'danger' : 'warning') }}">{{ __(ucfirst($settlement->reconciliation_status)) }}</span></td>
              <td>{{ $settlement->currency }} {{ number_format((float) $settlement->total_processed, 2) }}</td>
              <td>{{ $settlement->currency }} {{ number_format((float) $settlement->total_fees, 2) }}</td>
              <td>{{ $settlement->currency }} {{ number_format((float) $settlement->effective_amount, 2) }}</td>
              <td>{{ $settlement->transaction_count }}</td>
              <td class="{{ $settlement->mismatch_count ? 'text-danger font-weight-bold' : '' }}">{{ $settlement->mismatch_count }}</td>
              <td><a class="btn btn-sm btn-secondary" href="{{ route('admin.settlement_reconciliation.show', $settlement) }}">{{ __('Review') }}</a></td>
            </tr>
            @if ($settlement->last_error)<tr><td colspan="10" class="text-danger">{{ $settlement->last_error }}</td></tr>@endif
          @empty
            <tr><td colspan="10" class="text-center">{{ __('No settlements found.') }}</td></tr>
          @endforelse
        </tbody>
      </table></div>
      {{ $settlements->links() }}
    </div>
  </div>
@endsection
