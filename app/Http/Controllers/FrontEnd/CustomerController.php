<?php

namespace App\Http\Controllers\FrontEnd;

use App\Http\Controllers\Controller;
use App\Http\Helpers\UploadFile;
use App\Models\Admin;
use App\Models\BasicSettings\Basic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use App\Rules\MatchEmailRule;
use App\Rules\ImageMimeTypeRule;
use App\Models\BasicSettings\MailTemplate;
use App\Models\Customer;
use App\Models\Event\Booking;
use App\Models\Event\Wishlist;
use App\Models\Language;
use App\Rules\MatchOldPasswordRule;
use App\Services\PasswordResetService;
use App\Services\PasswordPolicy;
use App\Services\AuditLogger;
use App\Services\CustomerEmailVerificationService;
use App\Services\CustomerLoginCodeService;
use App\Services\GuestTicketClaimService;
use App\Services\ApplicationMailService;
use App\Services\AccountMfaService;
use App\Support\PublicImage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class CustomerController extends Controller
{
  private $admin_user_name;
  public function __construct()
  {
    $this->middleware(function ($request, $next) {
      $this->admin_user_name = optional(Admin::select('username')->first())->username;
      return $next($request);
    });
  }

  //index
  public function index()
  {
    // The TICA design's account page replaces the legacy customer dashboard.
    session()->reflash();
    return redirect('/account');
  }
  //signup
  public function signup()
  {
    session()->reflash();
    return redirect('/signup');
  }
  //create
  public function create(Request $request)
  {
    $request->merge([
      'fname' => trim((string) $request->input('fname')),
      'lname' => trim((string) $request->input('lname')),
      'username' => trim((string) $request->input('username')),
      'email' => mb_strtolower(trim((string) $request->input('email'))),
    ]);

    $rules = [
      'fname' => 'required',
      'lname' => 'required',
      'email' => ['required', 'email', 'unique:customers', \App\Rules\AccountTypeEmail::customer()],
      'username' => [
        'required',
        'alpha_dash',
        "not_in:$this->admin_user_name",
        Rule::unique('customers', 'username')
      ],
      'password' => ['required', 'confirmed', PasswordPolicy::rule()],
    ];

    $info = Basic::select('google_recaptcha_status')->first();
    if ($info->google_recaptcha_status == 1) {
      $rules['g-recaptcha-response'] = 'required|captcha';
    }

    $messages = [];

    if ($info->google_recaptcha_status == 1) {
      $messages['g-recaptcha-response.required'] = 'Please verify that you are not a robot.';
      $messages['g-recaptcha-response.captcha'] = 'Captcha error! try again later or contact site admin.';
    }

    $validated = $request->validate($rules, $messages);

    $customer = Customer::create([
      'fname' => trim((string) $validated['fname']),
      'lname' => trim((string) $validated['lname']),
      'username' => trim((string) $validated['username']),
      'email' => mb_strtolower(trim((string) $validated['email'])),
      'password' => Hash::make((string) $validated['password']),
      'verification_token' => null,
    ]);

    try {
      app(CustomerEmailVerificationService::class)->request($customer);
      Session::flash('success', 'A verification email has been queued for delivery.');
    } catch (\Throwable $exception) {
      report($exception);
      Session::flash('alert', 'Your account was created, but the verification email could not be queued. Please request a new link.');
    }

    return redirect()->route('customer.login');
  }

  public function verify_email()
  {
    return view('frontend.customer.verify-email');
  }

  public function send_verification_link(Request $request, CustomerEmailVerificationService $verifications)
  {
    $request->validate(['email' => 'required|email:rfc']);

    try {
      $customer = Customer::query()->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($request->email))])->first();
      if ($customer && !$customer->email_verified_at) {
        $verifications->request($customer);
      }
    } catch (\Throwable $exception) {
      report($exception);
    }

    return back()->with('success', 'If an unverified account matches that address, a verification link will be sent.');
  }

  public function signupVerify(
    Request $request,
    int $customer,
    CustomerEmailVerificationService $verifications
  ) {
    $verified = $verifications->verify(
      $customer,
      (string) $request->query('delivery'),
      (string) $request->query('email')
    );

    Session::flash('success', 'Your email has been verified.');
    Auth::guard('customer')->login($verified);
    $request->session()->regenerate();
    $this->claimPendingBooking($request, $verified);

    $redirectURL = $this->safeCustomerRedirect($request->session()->pull('redirectTo'));

    return $redirectURL ? redirect($redirectURL) : redirect()->route('customer.dashboard');
  }

  //login
  public function login(Request $request)
  {
    if ($request->input('redirectPath') == 'event_checkout') {
      $basic = Basic::select('event_guest_checkout_status')->first();
      $event_guest_checkout_status = $basic->event_guest_checkout_status;
      if ($event_guest_checkout_status != 1) {
        $url = url()->previous();
      } else {
        $url = route('check-out');
      }
    }
    if ($request->input('redirectPath') == 'checkout') {
      $url = url()->previous();
    }

    // when user have to redirect to course details page after login.
    if (isset($url)) {
      $request->session()->put('redirectTo', $url);
    }
    // The TICA design's log in page replaces the legacy view.
    $request->session()->reflash();
    return redirect('/login');
  }


  //authenticate
  public function authentication(Request $request, AccountMfaService $mfa)
  {
    // at first, get the url from session which will be redirect after login
    if ($request->session()->has('redirectTo')) {
      $redirectURL = $request->session()->get('redirectTo');
    } else {
      $redirectURL = null;
    }
    $rules = [
      'username' => 'required',
      'password' => 'required'
    ];

    $info = Basic::select('google_recaptcha_status')->first();
    if ($info->google_recaptcha_status == 1) {
      $rules['g-recaptcha-response'] = 'required|captcha';
    }

    $messages = [];

    if ($info->google_recaptcha_status == 1) {
      $messages['g-recaptcha-response.required'] = 'Please verify that you are not a robot.';
      $messages['g-recaptcha-response.captcha'] = 'Captcha error! try again later or contact site admin.';
    }

    $validator = Validator::make($request->all(), $rules, $messages);


    if ($validator->fails()) {
      return redirect()->back()->withErrors($validator->errors());
    }

    if (
      Auth::guard('customer')->attempt([
        'username' => $request->username,
        'password' => $request->password,
        'status' => 1,
      ])
    ) {
      $authAdmin = Auth::guard('customer')->user();

      // check whether the admin's account is active or not
      if ($authAdmin->status == 0) {
        Session::flash('alert', 'Sorry, your account has been deactivated!');
        // logout auth admin as condition not satisfied
        Auth::guard('customer')->logout();

        return redirect()->back();
      } elseif ($authAdmin->email_verified_at == null) {
        Session::flash('alert', 'Sorry, Please verify your email address !');
        // logout auth admin as condition not satisfied
        Auth::guard('customer')->logout();

        return redirect()->back();
      } else {
        if ($mfa->enabled($authAdmin)) {
          $target = $this->safeCustomerRedirect($redirectURL) ?: '/account';
          $mfa->beginLogin($request, 'customer', $authAdmin, $target);
          return redirect()->route('mfa.login.challenge');
        }
        $request->session()->regenerate();
        $this->claimPendingBooking($request, $authAdmin);
        // otherwise, redirect auth user to next url
        if ($redirectURL == null) {
          return redirect()->route('customer.dashboard');
        } else {
          // before, redirect to next url forget the session value
          $request->session()->forget('redirectTo');

          return redirect($this->safeCustomerRedirect($redirectURL) ?: route('customer.dashboard'));
        }
      }
    } else {
      $login = trim((string) $request->username);
      $moved = \App\Services\AccountTypeGuard::hasMigrationColumns()
        && Customer::query()->whereNotNull('migrated_to_organizer_id')
          ->where(fn ($q) => $q->where('username', $login)->orWhereRaw('LOWER(email) = ?', [mb_strtolower($login)]))
          ->exists();
      if ($moved) {
        return redirect('/login?role=org')->with('alert', \App\Services\AccountTypeGuard::upgradedMessage())->with('switch_role', 'org');
      }
      return redirect()->back()->with('alert', 'Oops, Username or password does not match!');
    }
  }

  public function requestLoginCode(Request $request, CustomerLoginCodeService $codes)
  {
    $validated = $request->validate(['email' => ['required', 'email:rfc', 'max:255']]);
    $codes->request($validated['email']);
    return back()->with('success', 'If an active account matches that email, a six-digit code has been sent.');
  }

  public function verifyLoginCode(Request $request, CustomerLoginCodeService $codes)
  {
    $validated = $request->validate([
      'email' => ['required', 'email:rfc', 'max:255'],
      'code' => ['required', 'digits:6'],
    ]);
    $customer = $codes->consume($validated['email'], $validated['code']);
    if ($customer->two_factor_enabled_at !== null) {
      return back()->with('alert', 'This account uses two-step verification. Sign in with your password first.');
    }
    Auth::guard('customer')->login($customer);
    $request->session()->regenerate();
    $this->claimPendingBooking($request, $customer);
    return redirect()->intended(route('customer.dashboard'));
  }

  public function claimTickets(Request $request, int $booking)
  {
    if (Auth::guard('customer')->check()) {
      app(GuestTicketClaimService::class)->claim($booking, Auth::guard('customer')->user());
      return redirect()->route('customer.booking_details', $booking)->with('success', 'Tickets saved to your account.');
    }
    $request->session()->put('claim_booking_id', $booking);
    $request->session()->put('url.intended', route('customer.booking_details', $booking));
    return redirect()->route('customer.login')->with('success', 'Sign in or create an account with the booking email to save these tickets.');
  }

  private function claimPendingBooking(Request $request, Customer $customer): void
  {
    $bookingId = (int) $request->session()->pull('claim_booking_id', 0);
    if ($bookingId > 0) app(GuestTicketClaimService::class)->claim($bookingId, $customer);
  }
  //forget_passord
  public function forget_passord()
  {
    session()->reflash();
    return redirect('/forgot');
  }
  //forget_mail
  public function forget_mail(Request $request)
  {
    $rules = [
      'email' => [
        'required',
        'email:rfc,dns',
        new MatchEmailRule('customer')
      ]
    ];

    $validator = Validator::make($request->all(), $rules);

    if ($validator->fails()) {
      return redirect()->back()->withErrors($validator)->withInput();
    }

    $user = Customer::where('email', $request->email)->firstOrFail();

    // first, get the mail template information from db
    $mailTemplate = MailTemplate::where('mail_type', 'reset_password')->first();
    $mailSubject = $mailTemplate->mail_subject;
    $mailBody = $mailTemplate->mail_body;

    // second, send a password reset link to user via the configured transport
    $info = DB::table('basic_settings')
      ->select('website_title')
      ->first();

    $name = $user->username ?: trim($user->fname . ' ' . $user->lname);
    $token = (new PasswordResetService())->issue($user);

    $link = '<a href="' . e(route('customer.reset.password', ['token' => $token, 'email' => $user->email])) . '">Click Here</a>';

    $mailBody = str_replace('{customer_name}', e($name), $mailBody);
    $mailBody = str_replace('{password_reset_link}', $link, $mailBody);
    $mailBody = str_replace('{website_title}', e((string) $info->website_title), $mailBody);

    try {
      app(ApplicationMailService::class)->queueHtml(
        'customer_password_reset', $request->email, $mailSubject, $mailBody, [], null, $user
      );

      Session::flash('success', 'A password reset email has been queued.');
    } catch (\Exception $e) {
      Session::flash('error', 'The reset email could not be queued.');
    }

    return redirect()->back();
  }
  //reset_password
  public function reset_password(Request $request)
  {
    return view('frontend.customer.reset-password');
  }
  //update_password
  public function update_password(Request $request)
  {
    $request->validate([
      'password' => ['required', 'confirmed', PasswordPolicy::rule()],
      'token' => 'required',
      'email' => 'required|email',
    ]);
    (new PasswordResetService())->consume(
      Customer::class,
      $request->email,
      $request->token,
      $request->password
    );
    Session::flash('success', 'Your password has been reset.');

    return redirect()->route('customer.login');
  }
  public function logout(Request $request)
  {
    if ($request->session()->get('secret_login')
      && (int) $request->session()->get('impersonator_admin_id') === (int) Auth::guard('admin')->id()
      && Auth::guard('admin')->check()
      && Auth::guard('customer')->check()) {
      return app(\App\Http\Controllers\BackEnd\Customer\AdminImpersonationController::class)->destroy($request);
    }

    Auth::guard('customer')->logout();
    Session::forget(['secret_login', 'impersonator_admin_id', 'impersonation_customer_id', 'impersonation_started_at']);
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect()->route('customer.login');
  }
  //change_password
  public function change_password()
  {
    session()->reflash();
    return redirect('/account#profile');
  }
  //update_password
  public function updated_password(Request $request)
  {
    $rules = [
      'current_password' => [
        'required',
        new MatchOldPasswordRule('customer')

      ],
      'new_password' => ['required', 'confirmed', PasswordPolicy::rule()],
      'new_password_confirmation' => 'required'
    ];

    $messages = [
      'new_password.confirmed' => 'Password confirmation does not match.',
      'new_password_confirmation.required' => 'The confirm new password field is required.'
    ];

    $validator = Validator::make($request->all(), $rules, $messages);

    if ($validator->fails()) {
      // The account page sends this in the background and shows the errors itself.
      if ($request->expectsJson()) {
        return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
      }
      return redirect()->back()->withErrors($validator)->withInput();
    }

    $customer = Auth::guard('customer')->user();

    $customer->update([
      'password' => Hash::make($request->new_password)
    ]);
    AuditLogger::record('customer.password_changed', $customer);

    if ($request->expectsJson()) {
      return response()->json(['message' => 'Password updated successfully!']);
    }

    Session::flash('success', 'Password updated successfully!');

    return back();
  }
  //edit_profile
  public function edit_profile()
  {
    session()->reflash();
    return redirect('/account#profile');
  }
  //update_profile
  public function update_profile(Request $request, CustomerEmailVerificationService $verifications)
  {
    $customer = Auth::guard('customer')->user();
    $requestedEmail = mb_strtolower(trim((string) $request->input('email')));
    $request->merge([
      'fname' => trim((string) $request->input('fname')),
      'lname' => trim((string) $request->input('lname')),
      'username' => trim((string) $request->input('username')),
      'email' => $requestedEmail,
    ]);
    $emailChanged = !hash_equals(
      mb_strtolower(trim((string) $customer->email)),
      $requestedEmail
    );

    $validated = $request->validate([
      'fname' => 'required|string|max:100',
      'lname' => 'required|string|max:100',
      'email' => [
        'required',
        'string',
        'email:rfc',
        'max:254',
        Rule::unique('customers', 'email')->ignore($customer->id),
        \App\Rules\AccountTypeEmail::customer(),
      ],
      'username' => [
        'required',
        'string',
        'alpha_dash',
        'max:100',
        "not_in:$this->admin_user_name",
        Rule::unique('customers', 'username')->ignore($customer->id)
      ],
      'phone' => 'nullable|string|max:40',
      'country' => 'nullable|string|max:100',
      'state' => 'nullable|string|max:100',
      'city' => 'nullable|string|max:100',
      'zip_code' => 'nullable|string|max:30',
      'address' => 'nullable|string|max:500',
      'photo' => ['nullable', 'file', new ImageMimeTypeRule()],
      'current_password' => $emailChanged
        ? ['required', new MatchOldPasswordRule('customer')]
        : ['nullable'],
    ]);

    $profile = [
      'fname' => trim((string) $validated['fname']),
      'lname' => trim((string) $validated['lname']),
      'email' => $requestedEmail,
      'username' => trim((string) $validated['username']),
      'phone' => trim((string) ($validated['phone'] ?? '')) ?: null,
      'country' => trim((string) ($validated['country'] ?? '')) ?: null,
      'state' => trim((string) ($validated['state'] ?? '')) ?: null,
      'city' => trim((string) ($validated['city'] ?? '')) ?: null,
      'zip_code' => trim((string) ($validated['zip_code'] ?? '')) ?: null,
      'address' => trim((string) ($validated['address'] ?? '')) ?: null,
    ];

    $file = $request->file('photo');
    if ($file) {
      $directory = public_path('assets/admin/img/customer-profile/');
      $fileName = PublicImage::store($file, 'assets/admin/img/customer-profile', 800);
      UploadFile::delete($directory, (string) $customer->photo);
      $profile['photo'] = $fileName;
    }

    if ($emailChanged) {
      $profile['email_verified_at'] = null;
      $profile['verification_token'] = null;
    }

    $changedFields = array_keys(array_filter(
      $profile,
      fn ($value, $key) => $customer->getAttribute($key) !== $value,
      ARRAY_FILTER_USE_BOTH
    ));
    $customer->forceFill($profile)->save();
    AuditLogger::record('customer.profile_updated', $customer, [], [], [
      'changed_fields' => $changedFields,
      'email_reverification_required' => $emailChanged,
    ]);

    if ($emailChanged) {
      $verificationQueued = true;
      try {
        $verifications->request($customer->fresh());
      } catch (\Throwable $exception) {
        report($exception);
        $verificationQueued = false;
      }
      Auth::guard('customer')->logout();
      $request->session()->invalidate();
      $request->session()->regenerateToken();

      return redirect()->route('customer.login')->with(
        $verificationQueued ? 'success' : 'alert',
        $verificationQueued
          ? 'Your email was updated. Verify the new address before signing in again.'
          : 'Your email was updated, but the verification message could not be queued. Request a new link before signing in.'
      );
    }

    $customer = $customer->fresh();
    if ($request->expectsJson()) {
      return response()->json([
        'message' => 'Your profile has been updated.',
        'profile' => [
          'photo' => PublicImage::url('assets/admin/img/customer-profile', $customer->photo, $customer->updated_at),
        ],
      ]);
    }

    Session::flash('success', 'Your profile has been successfully updated!');

    return back();
  }
  //wishlist
  public function wishlist()
  {
    session()->reflash();
    return redirect('/account#saved');
  }
  //remove_wishlist
  //add_to_wishlist
  public function remove_wishlist($id)
  {
    if (Auth::guard('customer')->check()) {
      $remove = Wishlist::where([['event_id', $id], ['customer_id', Auth::guard('customer')->user()->id]])->first();
      if ($remove) {
        $remove->delete();
        $notification = array('message' => 'Removed from wishlist successfully..!', 'alert-type' => 'info');
      } else {
        $notification = array('message' => 'Something went wrong', 'alert-type' => 'danger');
      }
      return back()->with($notification);
    } else {
      return redirect()->route('customer.login');
    }
  }

  public function facebookRedirect()
  {
    return Socialite::driver('facebook')->redirect();
  }

  public function handleFacebookCallback()
  {
    return $this->authenticationViaProvider('facebook');
  }

  public function handleGoogleCallback(string $callback)
  {
    return $this->authenticationViaProvider('google', $callback);
  }

  public function authenticationViaProvider($driver, ?string $callback = null)
  {
    try {
      $provider = Socialite::driver($driver);
      if ($callback !== null) {
        $provider->redirectUrl($callback);
      }
      $user = $provider->user();
      $guard = app(\App\Services\AccountTypeGuard::class);
      $isUser = Customer::where('provider_id', $user->id)->first();
      // One email, one account type: an upgraded customer logs in as an organiser now.
      if ($isUser && \App\Services\AccountTypeGuard::hasMigrationColumns() && $isUser->migrated_to_organizer_id) {
        return redirect('/login?role=org')->with('alert', \App\Services\AccountTypeGuard::upgradedMessage())->with('switch_role', 'org');
      }
      // Someone who signed up with email and later uses "Continue with Google" with the
      // same, Google-verified address gets their existing account, not a duplicate.
      $verifiedEmail = $driver === 'google' && (bool) data_get($user->user, 'email_verified', data_get($user->user, 'verified_email', false));
      if (!$isUser && filled($user->getEmail()) && $guard->migratedCustomer($user->getEmail()) && !$guard->customer($user->getEmail())) {
        return redirect('/login?role=org')->with('alert', \App\Services\AccountTypeGuard::upgradedMessage())->with('switch_role', 'org');
      }
      if (!$isUser && $verifiedEmail && filled($user->getEmail())) {
        $isUser = $guard->customer($user->getEmail());
        if ($isUser) {
          $firstVerification = !$isUser->email_verified_at;
          $isUser->forceFill(['provider' => $driver, 'provider_id' => $user->id, 'email_verified_at' => $isUser->email_verified_at ?: now()])->save();
          if ($firstVerification && (int) $isUser->status === 1) {
            app(\App\Services\CustomerEmailVerificationService::class)->sendWelcome($isUser);
          }
        }
      }

      if ($isUser) {
        if ((int) $isUser->status !== 1) {
          return redirect()->route('customer.login')
            ->with('alert', 'Sorry, your account has been deactivated!');
        }

        // Older Google accounts used the provider's numeric subject ID as the
        // public username. Replace that implementation detail with a readable,
        // unique username the next time the customer signs in with Google.
        if ($driver === 'google' && $this->hasProviderGeneratedUsername($isUser)) {
          $isUser->forceFill([
            'username' => $this->uniqueCustomerUsername(
              (string) ($user->getName() ?: $isUser->fname),
              (string) ($user->getEmail() ?: $isUser->email),
              (int) $isUser->id
            ),
          ])->save();
        }

        $redirectURL = $this->safeCustomerRedirect(request()->session()->pull('redirectTo'));
        if (app(AccountMfaService::class)->enabled($isUser)) {
          Auth::guard('customer')->login($isUser);
          app(AccountMfaService::class)->beginLogin(request(), 'customer', $isUser, $redirectURL ?: '/account');
          return redirect()->route('mfa.login.challenge');
        }
        Auth::guard('customer')->login($isUser);
        request()->session()->regenerate();
        return $redirectURL ? redirect($redirectURL) : redirect()->route('customer.dashboard');
      } else {
        // Never create a customer for an email that belongs to an organiser.
        $conflict = $guard->conflict(\App\Services\AccountTypeGuard::CUSTOMER, (string) $user->getEmail());
        if ($conflict) {
          rescue(fn () => \App\Services\AuditLogger::record('account_type.google_blocked', null, [], [], ['as' => 'customer', 'existing' => $conflict['type']]), null, false);
          return redirect('/login?role=org')->with('alert', $conflict['message'])->with('switch_role', 'org');
        }
        // Store the provider avatar in the same durable object store used by
        // regular profile uploads. Vercel's bundled public directory is read-only.
        // The profile photo is a nice-to-have: a failed download never blocks signing in.
        $avatarName = rescue(function () use ($user, $driver) {
          $avatarResponse = Http::accept('image/*')->timeout(12)->get((string) $user->getAvatar());
          if (!$avatarResponse->successful()) {
            return null;
          }
          $contentType = strtolower(trim(strtok((string) $avatarResponse->header('Content-Type'), ';') ?: ''));
          $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'][$contentType] ?? null;
          $fileContents = $avatarResponse->body();
          if (!$extension || $fileContents === '' || strlen($fileContents) > 5 * 1024 * 1024) {
            return null;
          }
          $name = hash('sha256', $driver . '|' . $user->getId()) . '.' . $extension;
          UploadFile::storeContents(public_path('assets/admin/img/customer-profile/'), $fileContents, $name, $contentType);

          return $name;
        }, null, false);

        $displayName = trim((string) ($user->getName() ?: Str::before((string) $user->getEmail(), '@')));
        $createUser = Customer::create([
          'photo' => $avatarName,
          'fname' => $displayName,
          'email' => $user->email,
          'username' => $this->uniqueCustomerUsername($displayName, (string) $user->getEmail()),
          'provider' => $driver,
          'provider_id' => $user->id,
          'password' => Hash::make(Str::random(40)),
          'email_verified_at' => now()
        ]);

        if ($verifiedEmail) {
          app(\App\Services\CustomerEmailVerificationService::class)->sendWelcome($createUser);
        }
        Auth::guard('customer')->login($createUser);
        request()->session()->regenerate();
        $redirectURL = $this->safeCustomerRedirect(request()->session()->pull('redirectTo'));
        return $redirectURL ? redirect($redirectURL) : redirect()->route('customer.dashboard');
      }
    } catch (Throwable $e) {
      Log::warning('customer.social_authentication_failed', [
        'provider' => $driver,
        'exception' => $e::class,
      ]);

      return redirect()->route('customer.login')
        ->with('alert', 'Social sign-in could not be completed. Please try again.');
    }
  }

  private function safeCustomerRedirect(?string $url): ?string
  {
    if (!$url) {
      return null;
    }

    if (Str::startsWith($url, '/') && !Str::startsWith($url, '//')) {
      return $url;
    }

    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['host']) || strcasecmp($parts['host'], request()->getHost()) !== 0) {
      return null;
    }

    if (isset($parts['scheme']) && !in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
      return null;
    }

    return $url;
  }

  private function hasProviderGeneratedUsername(Customer $customer): bool
  {
    $username = trim((string) $customer->username);

    return $username === ''
      || ctype_digit($username)
      || ($customer->provider_id !== null && hash_equals((string) $customer->provider_id, $username));
  }

  private function uniqueCustomerUsername(string $displayName, string $email, ?int $ignoreCustomerId = null): string
  {
    $seed = Str::studly(Str::ascii(trim($displayName)));
    if ($seed === '') {
      $seed = Str::studly(Str::ascii(Str::before($email, '@')));
    }
    $base = mb_substr(preg_replace('/[^A-Za-z0-9_-]/', '', $seed) ?: 'TicaGuest', 0, 30);
    $candidate = $base;

    for ($suffix = 2; $this->customerUsernameExists($candidate, $ignoreCustomerId); $suffix++) {
      $suffixText = (string) $suffix;
      $candidate = mb_substr($base, 0, 30 - strlen($suffixText)) . $suffixText;
    }

    return $candidate;
  }

  private function customerUsernameExists(string $username, ?int $ignoreCustomerId): bool
  {
    $query = Customer::query()->whereRaw('LOWER(username) = ?', [mb_strtolower($username)]);
    if ($ignoreCustomerId !== null) {
      $query->where('id', '!=', $ignoreCustomerId);
    }

    return $query->exists()
      || ($this->admin_user_name !== null && strcasecmp((string) $this->admin_user_name, $username) === 0);
  }
}
