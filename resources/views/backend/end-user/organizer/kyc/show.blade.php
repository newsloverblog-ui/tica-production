@extends('backend.layout')

@section('style')
  <link rel="stylesheet" href="{{ asset('assets/tica-ui/css/admin-kyc-review.css') }}?v={{ tica_asset_version('assets/tica-ui/css/admin-kyc-review.css') }}">
@endsection

@section('content')
  @php
    $status = $submission->status;
    $organizer = $submission->organizer;
    $identity = [
      __('Legal name') => $submission->legal_name,
      __('Entity type') => __(ucfirst($submission->entity_type)),
      __('Business name') => $submission->business_name,
      __('Registration number') => $submission->registration_number,
      __('ID type') => __(\Illuminate\Support\Str::headline($submission->id_type)),
    ];
    $lost = $submission->documents->filter(fn ($document) => !($available[$document->id] ?? false))->count();
    $statusLabel = ['pending' => __('Waiting for review'), 'verified' => __('Verified'), 'rejected' => __('Changes requested')][$status] ?? __(ucfirst($status));
    $defaultDecision = old('decision', $lost > 0 ? 'resubmit' : '');
  @endphp

  <div class="kyc-review">
    <a class="kyc-review__back" href="{{ route('admin.organizer_kyc.index') }}">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>{{ __('Identity checks') }}
    </a>

    <header class="kyc-review__header">
      <div class="kyc-review__who">
        <span class="kyc-review__avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($submission->legal_name ?: ($organizer->username ?? '?'), 0, 1)) }}</span>
        <div>
          <h1>{{ $submission->legal_name }}</h1>
          <p>{{ $organizer->username ?? '—' }} <span aria-hidden="true">·</span> {{ $organizer->email ?? '—' }}</p>
        </div>
      </div>
      <div class="kyc-review__meta">
        <span class="kyc-review__status" data-status="{{ $status }}">{{ $statusLabel }}</span>
        <span class="kyc-review__date">{{ __('Sent :date', ['date' => $submission->submitted_at?->translatedFormat('j M Y, g:i A') ?? '—']) }}</span>
      </div>
    </header>

    @if ($lost > 0 && $status === 'pending')
      <div class="kyc-review__alert" role="status">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 9v4m0 4h.01M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/></svg>
        <div>
          <strong>{{ trans_choice('{1} One document can\'t be opened|[2,*] :count documents can\'t be opened', $lost, ['count' => $lost]) }}</strong>
          <p>{{ __('It was sent before secure storage was set up and was wiped from the server. Ask the organizer to upload it again; they\'ll get an email and a dashboard notice.') }}</p>
        </div>
      </div>
    @endif

    <div class="kyc-review__grid">
      <section class="kyc-review__card kyc-review__documents-card" aria-labelledby="kyc-documents">
        <h2 id="kyc-documents">{{ __('Documents') }}</h2>
        <div class="kyc-review__documents">
          @forelse ($submission->documents as $document)
            @php
              $label = __(\Illuminate\Support\Str::headline($document->document_type));
              $isAvailable = $available[$document->id] ?? false;
              $isImage = in_array($document->mime_type, ['image/jpeg', 'image/png'], true);
              $previewUrl = route('admin.organizer_kyc.document', ['document' => $document, 'preview' => 1]);
            @endphp
            <article class="kyc-doc{{ $isAvailable ? '' : ' kyc-doc--lost' }}">
              @if ($isAvailable && $isImage)
                <a class="kyc-doc__preview" href="{{ $previewUrl }}" target="_blank" rel="noopener noreferrer" aria-label="{{ __('Open :document full size (new tab)', ['document' => $label]) }}">
                  <img src="{{ $previewUrl }}" alt="{{ __(':document submitted by the organizer', ['document' => $label]) }}" loading="lazy">
                </a>
              @elseif ($isAvailable)
                <a class="kyc-doc__preview kyc-doc__preview--file" href="{{ $previewUrl }}" target="_blank" rel="noopener noreferrer" aria-label="{{ __('Open :document (new tab)', ['document' => $label]) }}">
                  <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/></svg>
                  <span>{{ __('PDF document') }}</span>
                </a>
              @else
                <div class="kyc-doc__preview kyc-doc__preview--lost">
                  <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9.5 12.5l5 5m0-5l-5 5"/></svg>
                  <span>{{ __('File no longer stored') }}</span>
                </div>
              @endif
              <div class="kyc-doc__body">
                <div class="kyc-doc__name">
                  <strong>{{ $label }}</strong>
                  <span>{{ \Illuminate\Support\Str::upper(pathinfo($document->original_name, PATHINFO_EXTENSION) ?: 'file') }} · {{ number_format($document->size / 1024, 0) }} KB</span>
                </div>
                @if ($isAvailable)
                  <div class="kyc-doc__actions">
                    <a href="{{ $previewUrl }}" target="_blank" rel="noopener noreferrer">{{ __('Open') }}<span class="sr-only"> {{ $label }} {{ __('(new tab)') }}</span></a>
                    <a href="{{ route('admin.organizer_kyc.document', $document) }}">{{ __('Download') }}<span class="sr-only"> {{ $label }}</span></a>
                  </div>
                @else
                  <span class="kyc-doc__lost-tag">{{ __('Needs a new upload') }}</span>
                @endif
              </div>
            </article>
          @empty
            <p class="kyc-review__empty">{{ __('No documents were sent with this check.') }}</p>
          @endforelse
        </div>
      </section>

      <aside class="kyc-review__side">
        <section class="kyc-review__card" aria-labelledby="kyc-identity">
          <h2 id="kyc-identity">{{ __('Details they gave') }}</h2>
          <dl class="kyc-review__details">
            @foreach ($identity as $label => $value)
              @if (filled($value))
                <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
              @endif
            @endforeach
          </dl>
        </section>

        <section class="kyc-review__card" aria-labelledby="kyc-decision-title">
          <h2 id="kyc-decision-title">{{ __('Decision') }}</h2>
          @if ($status === 'pending')
            <form method="post" action="{{ route('admin.organizer_kyc.review', $submission) }}" class="kyc-decide" id="kycDecide">
              @csrf
              <fieldset>
                <legend class="sr-only">{{ __('Review outcome') }}</legend>
                <label class="kyc-choice">
                  <input type="radio" name="decision" value="verified" @checked($defaultDecision === 'verified') @disabled($lost > 0)>
                  <span><b>{{ __('Verify organizer') }}</b><small>{{ $lost > 0 ? __('Open every document before verifying.') : __('They can be paid out to an account in this name.') }}</small></span>
                </label>
                <label class="kyc-choice">
                  <input type="radio" name="decision" value="resubmit" @checked($defaultDecision === 'resubmit')>
                  <span><b>{{ __('Ask for new documents') }}</b><small>{{ __('They upload again. Nothing is held against them.') }}</small></span>
                </label>
                <label class="kyc-choice kyc-choice--danger">
                  <input type="radio" name="decision" value="rejected" @checked($defaultDecision === 'rejected')>
                  <span><b>{{ __('Reject') }}</b><small>{{ __('The details don\'t match or look wrong.') }}</small></span>
                </label>
              </fieldset>
              @error('decision')<p class="kyc-decide__error">{{ $message }}</p>@enderror
              <div class="kyc-decide__note" id="kycNote" hidden>
                <label for="kycReasonText">{{ __('Note to the organizer') }}</label>
                <textarea name="rejection_reason" id="kycReasonText" rows="4" maxlength="2000"
                  data-resubmit="{{ \App\Http\Controllers\BackEnd\Organizer\OrganizerKycReviewController::RESUBMIT_NOTE }}">{{ old('rejection_reason') }}</textarea>
                @error('rejection_reason')<p class="kyc-decide__error">{{ $message }}</p>@enderror
                <small>{{ __('They see this in their email and dashboard.') }}</small>
              </div>
              <button class="kyc-decide__submit" type="submit" id="kycSubmit">{{ __('Save decision') }}</button>
            </form>
          @else
            <dl class="kyc-review__details">
              <div><dt>{{ __('Outcome') }}</dt><dd>{{ $statusLabel }}</dd></div>
              <div><dt>{{ __('Reviewed') }}</dt><dd>{{ $submission->reviewed_at?->translatedFormat('j M Y, g:i A') ?: '—' }}</dd></div>
              @if ($submission->rejection_reason)
                <div><dt>{{ __('Note sent') }}</dt><dd>{{ $submission->rejection_reason }}</dd></div>
              @endif
            </dl>
          @endif
        </section>
      </aside>
    </div>
  </div>
@endsection

@section('script')
  @if ($status === 'pending')
    <script>
      (() => {
        const form = document.getElementById('kycDecide');
        const note = document.getElementById('kycNote');
        const text = document.getElementById('kycReasonText');
        const submit = document.getElementById('kycSubmit');
        const labels = { verified: @json(__('Verify organizer')), resubmit: @json(__('Ask for new documents')), rejected: @json(__('Reject check')) };
        const sync = () => {
          const choice = form.querySelector('input[name=decision]:checked');
          const value = choice ? choice.value : '';
          note.hidden = value === '' || value === 'verified';
          text.required = value === 'rejected';
          if (value === 'resubmit' && text.value.trim() === '') text.value = text.dataset.resubmit;
          if (value === 'rejected' && text.value === text.dataset.resubmit) text.value = '';
          submit.textContent = labels[value] || @json(__('Save decision'));
          submit.dataset.tone = value;
        };
        form.addEventListener('change', sync);
        sync();
      })();
    </script>
  @endif
@endsection
