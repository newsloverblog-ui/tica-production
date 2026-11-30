@extends('backend.layout')

@section('content')
  @php
    $returnFilters = request()->only(['search', 'status', 'from_date', 'to_date', 'language', 'page']);
  @endphp
  <section class="withdraw-queue withdraw-review" aria-labelledby="withdraw-review-title">
    <a class="withdraw-review__back" href="{{ route('admin.withdraw.withdraw_request', $returnFilters) }}">{{ __('Back to payout requests') }}</a>
    @include('backend.withdraw.history.review-card')
  </section>
@endsection
