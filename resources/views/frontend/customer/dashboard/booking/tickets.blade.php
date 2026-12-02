@extends('frontend.layout')

@section('pageHeading', __('Your tickets'))
@section('robots', 'noindex, nofollow')

@section('custom-style')
  <link rel="stylesheet" href="{{ asset('assets/tica-ui/css/admission-ticket.css') }}?v={{ tica_asset_version('assets/tica-ui/css/admission-ticket.css') }}">
@endsection

@section('content')
  <main class="ticket-viewer">
    <a class="ticket-viewer__back" href="{{ url('/account#tickets') }}">← {{ __('My tickets') }}</a>
    <header class="ticket-viewer__header">
      <div>
        <h1>{{ __('Your tickets') }}</h1>
        <p>{{ $booking->order_reference }}</p>
      </div>
      <div class="ticket-viewer__actions">
        <a href="{{ route('customer.booking.manage', $booking->id) }}">{{ __('Manage booking') }}</a>
        @if ($ticketUnits->contains(fn ($ticket) => filled($ticket->qr_data_uri)))
          <a class="ticket-viewer__download" href="{{ route('customer.booking.current-tickets', $booking->id) }}">{{ __('Download PDF') }}</a>
        @endif
      </div>
    </header>
    @if (session('error'))
      <p class="ticket-viewer__notice" role="alert">{{ session('error') }}</p>
    @endif
    <div class="ticket-viewer__list">
      @forelse ($ticketUnits as $ticket)
        @include('frontend.event.partials.admission-ticket', ['ticket' => $ticket])
      @empty
        <p class="ticket-viewer__notice">{{ $unavailable ?? __('There are no tickets available for this booking.') }}</p>
      @endforelse
    </div>
  </main>
@endsection
