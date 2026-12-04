@extends('backend.layout')

@section('style')
  <link rel="stylesheet" href="{{ asset('assets/tica-ui/css/admin-kyc-review.css') }}?v={{ tica_asset_version('assets/tica-ui/css/admin-kyc-review.css') }}">
@endsection

@section('content')
  @php
    $status = $submission->status;
    $identity = [
      __('Legal name') => $submission->legal_name,
      __('Entity type') => __(ucfirst($submission->entity_type)),
      __('Business name') => $submission->business_name,
      __('Registration number') => $submission->registration_number,
      __('ID type') => __(\Illuminate\Support\Str::headline($submission->id_type)),
    ];
  @endphp
  <div class="kyc-review">
    <header class="kyc-review__header">
      <a class="kyc-review__back" href="{{ route('admin.organizer_kyc.index') }}">
        <i class="fas fa-arrow-left" aria-hidden="true"></i> {{ __('Identity checks') }}
      </a>
      <h1>{{ __('Organizer verification') }}</h1>
      <p>{{ $submission->organizer->username }} <span aria-hidden="true">·</span> {{ $submission->organizer->email }}</p>
    </header>

    <div class="kyc-review__grid">
      <section class="kyc-review__panel" aria-labelledby="kyc-documents">
        <h2 id="kyc-documents">{{ __('Submitted documents') }}</h2>
        <div class="kyc-review__documents">
          @forelse ($submission->documents as $document)
            @php($label = __(\Illuminate\Support\Str::headline($document->document_type)))
            <div class="kyc-review__document">
              <i class="far fa-file-alt kyc-review__file-icon" aria-hidden="true"></i>
              <div class="kyc-review__file">
                <strong>{{ $label }}</strong>
                <span>{{ $document->original_name }} · {{ number_format($document->size / 1024, 0) }} KB</span>
              </div>
              <div class="kyc-review__actions">
                <a class="kyc-review__view" href="{{ route('admin.organizer_kyc.document', ['document' => $document, 'preview' => 1]) }}" target="_blank" rel="noopener noreferrer"
                  aria-label="{{ __('View :document (opens in a new tab)', ['document' => $label]) }}">{{ __('View') }} <span aria-hidden="true">↗</span></a>
                <a href="{{ route('admin.organizer_kyc.document', $document) }}" aria-label="{{ __('Download :document', ['document' => $label]) }}">{{ __('Download') }}</a>
              </div>
            </div>
          @empty
            <p>{{ __('No documents were submitted.') }}</p>
          @endforelse
        </div>
      </section>

      <section class="kyc-review__panel kyc-review__identity" aria-labelledby="kyc-identity">
        <h2 id="kyc-identity">{{ __('Submitted identity') }}</h2>
        <dl class="kyc-review__details">
          @foreach ($identity as $label => $value)
            @if (filled($value))
              <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
            @endif
          @endforeach
        </dl>
      </section>

      <section class="kyc-review__panel kyc-review__decision" aria-labelledby="kyc-decision-title">
        <div class="kyc-review__panel-head">
          <h2 id="kyc-decision-title">{{ __('Decision') }}</h2>
          <span class="kyc-review__status" data-status="{{ $status }}">{{ __(ucfirst($status)) }}</span>
        </div>
        @if ($status === 'pending')
          <form method="post" action="{{ route('admin.organizer_kyc.review', $submission) }}">
            @csrf
            <div class="form-group">
              <label for="kycDecision">{{ __('Review outcome') }}</label>
              <select name="decision" id="kycDecision" class="form-control" required>
                <option value="">{{ __('Select an outcome') }}</option>
                <option value="verified" @selected(old('decision') === 'verified')>{{ __('Verify organizer') }}</option>
                <option value="rejected" @selected(old('decision') === 'rejected')>{{ __('Reject submission') }}</option>
              </select>
              @error('decision')<p class="text-danger mt-2">{{ $message }}</p>@enderror
            </div>
            <div class="form-group" id="kycReason">
              <label for="kycReasonText">{{ __('Rejection reason') }}</label>
              <textarea name="rejection_reason" id="kycReasonText" class="form-control" rows="4" maxlength="2000">{{ old('rejection_reason') }}</textarea>
              @error('rejection_reason')<p class="text-danger mt-2">{{ $message }}</p>@enderror
            </div>
            <button class="btn btn-primary" type="submit">{{ __('Save decision') }}</button>
          </form>
        @else
          <dl class="kyc-review__details">
            <div><dt>{{ __('Reviewed') }}</dt><dd>{{ $submission->reviewed_at?->translatedFormat('j M Y · g:i A') ?: '—' }}</dd></div>
            @if ($submission->rejection_reason)
              <div><dt>{{ __('Reason') }}</dt><dd>{{ $submission->rejection_reason }}</dd></div>
            @endif
          </dl>
        @endif
      </section>
    </div>
  </div>
@endsection

@section('script')
  @if ($status === 'pending')
    <script>
      (() => {
        const decision = document.getElementById('kycDecision');
        const reason = document.getElementById('kycReason');
        const input = document.getElementById('kycReasonText');
        const sync = () => {
          input.required = decision.value === 'rejected';
          reason.hidden = !input.required;
        };
        decision.addEventListener('change', sync);
        sync();
      })();
    </script>
  @endif
@endsection
