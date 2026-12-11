{{-- Google reCAPTCHA for the TICA log in and sign up forms, shown only when it is switched on in admin. --}}
@if (\App\Support\TicaCaptcha::active())
  <div class="au-f au-cap">{!! NoCaptcha::display() !!}<p class="au-err" id="g-recaptcha-response-e" hidden></p></div>
  {!! NoCaptcha::renderJs() !!}
@endif
