@extends('frontend.layout')
@section('body-class', 'tica-transactional')

@section('pageHeading', __('Ticket transfer'))

@section('content')
  @php
    $event = $invitation->ticket?->booking?->event;
    $maskedEmail = preg_replace('/(^.).*(@.*$)/', '$1••••$2', $invitation->recipient_email);
  @endphp
  <section class="py-120">
    <div class="container">
      <div class="row justify-content-center">
        <div class="col-lg-7">
          <div class="card border-0 shadow-sm">
            <div class="card-body p-4 p-md-5">
              <p class="transaction-kicker">{{ __('Single-use invitation') }}</p>
              <h1 class="mb-3">{{ __('A ticket is waiting for you') }}</h1>
              <p class="lead mb-4">
                {{ $invitation->recipient_name }}, {{ __('you have been invited to accept an admission for') }}
                <strong>{{ $event?->title ?? __('this event') }}</strong>.
              </p>

              <dl class="transaction-details">
                <div><dt>{{ __('Recipient') }}</dt><dd>{{ $maskedEmail }}</dd></div>
                <div><dt>{{ __('Expires') }}</dt><dd>{{ $invitation->expires_at->translatedFormat('D, M j, Y g:i a') }}</dd></div>
              </dl>
              <p class="transaction-note">{{ __('The old QR is invalidated only after acceptance.') }}</p>

              @if (!$customer)
                <p>{{ __('Sign in or create and verify an account using the recipient email address before accepting.') }}</p>
                <div class="d-flex flex-wrap" style="gap: .75rem;">
                  <a class="btn" href="{{ route('customer.login') }}">{{ __('Sign in to accept') }}</a>
                  <a class="btn btn-outline-secondary" href="{{ route('customer.signup') }}">{{ __('Create account') }}</a>
                </div>
              @elseif (!$emailMatches)
                <div class="alert alert-warning">
                  {{ __('This invitation belongs to a different email address. Sign in with the address that received the invitation.') }}
                </div>
                <form method="post" action="{{ route('customer.logout') }}">
                  @csrf
                  <button class="btn" type="submit">{{ __('Sign out and use another account') }}</button>
                </form>
              @else
                <p>{{ __('Accepting moves control of this admission to your account and creates a new QR code. The sender will no longer be able to use or manage it.') }}</p>
                <form method="post" action="{{ $acceptUrl }}">
                  @csrf
                  <button class="btn" type="submit">{{ __('Accept ticket securely') }}</button>
                </form>
              @endif
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>
@endsection
