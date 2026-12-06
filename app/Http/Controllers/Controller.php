<?php

namespace App\Http\Controllers;

use App\Models\Advertisement;
use App\Models\BasicSettings\Basic;
use App\Models\BasicSettings\PageHeading;
use App\Models\Language;
use App\Models\Subscriber;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Bus\DispatchesJobs;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;

class Controller extends BaseController
{
  use AuthorizesRequests, DispatchesJobs, ValidatesRequests;

  public function getCurrencyInfo()
  {
    $baseCurrencyInfo = Basic::select('base_currency_symbol', 'base_currency_symbol_position', 'base_currency_text', 'base_currency_text_position', 'base_currency_rate')
      ->first();

    return $baseCurrencyInfo;
  }


  public function getLanguage()
  {
    // get the current locale of this system
    if (Session::has('lang')) {
      $locale = Session::get('lang');
    }
    if (empty($locale)) {
      $language = request()->attributes->get(Language::class) ?? Language::where('is_default', 1)->first();
    } else {
      $language = Language::where('code', $locale)->first();
      if (empty($language)) {
        $language = Language::where('is_default', 1)->first();
      }
    }

    return $language;
  }


  public function getPageHeading($language)
  {
    if (URL::current() == Route::is('courses')) {
      $pageHeading = PageHeading::where('language_id', $language->id)->select('courses_page_title')->first();
    } else if (URL::current() == Route::is('course_details')) {
      $pageHeading = PageHeading::where('language_id', $language->id)->select('course_details_page_title')->first();
    } else if (URL::current() == Route::is('instructors')) {
      $pageHeading = PageHeading::where('language_id', $language->id)->select('instructors_page_title')->first();
    } else if (URL::current() == Route::is('blogs')) {
      $pageHeading = PageHeading::where('language_id', $language->id)->select('blog_page_title')->first();
    } else if (URL::current() == Route::is('blog_details')) {
      $pageHeading = PageHeading::where('language_id', $language->id)->select('blog_details_page_title')->first();
    } else if (URL::current() == Route::is('faqs')) {
      $pageHeading = PageHeading::where('language_id', $language->id)->select('faq_page_title')->first();
    } else if (URL::current() == Route::is('contact')) {
      $pageHeading = PageHeading::where('language_id', $language->id)->select('contact_page_title')->first();
    } else if (URL::current() == Route::is('user.login')) {
      $pageHeading = PageHeading::where('language_id', $language->id)->select('login_page_title')->first();
    } else if (URL::current() == Route::is('user.forget_password')) {
      $pageHeading = PageHeading::where('language_id', $language->id)->select('forget_password_page_title')->first();
    } else if (URL::current() == Route::is('user.signup')) {
      $pageHeading = PageHeading::where('language_id', $language->id)->select('signup_page_title')->first();
    }

    return $pageHeading;
  }


  public static function getBreadcrumb()
  {
    $breadcrumb = Basic::select('breadcrumb')->first();

    return $breadcrumb;
  }


  public function changeLanguage(Request $request)
  {
    // put the selected language in session
    $langCode = $request['lang_code'];

    $request->session()->put('lang', $langCode);

    return redirect()->back();
  }


  public function serviceUnavailable()
  {
    $info = DB::table('basic_settings')->select('maintenance_img', 'maintenance_msg')->first();

    return view('errors.503', compact('info'));
  }


  public function countAdView($id)
  {
    $updated = Advertisement::whereKey((int) $id)->increment('views');

    return $updated === 1
      ? response()->json(['success' => 'Advertisement view counted successfully.'])
      : response()->json(['error' => 'Advertisement not found.'], 404);
  }


  public function storeSubscriber(Request $request)
  {
    $rules = [
      'email_id' => 'required|string|email:rfc,dns|max:254'
    ];

    $messages = [
      'email_id.required' => 'Please enter your email address.',
    ];

    $validator = Validator::make($request->all(), $rules, $messages);

    if ($validator->fails()) {
      return Response::json([
        'error' => $validator->getMessageBag()
      ], 400);
    }

    $subscriber = Subscriber::firstOrNew([
      'email_id' => strtolower(trim($validator->validated()['email_id'])),
    ]);
    $consent = [
      'source' => 'website_footer',
      'subscribed_at' => now(),
      'unsubscribed_at' => null,
      'consent_ip_hash' => hash_hmac('sha256', (string) $request->ip(), (string) config('app.key')),
    ];
    $subscriber->fill(array_filter(
      $consent,
      fn ($value, $column) => Subscriber::hasConsentColumn($column),
      ARRAY_FILTER_USE_BOTH
    ))->save();

    return Response::json([
      'success' => 'You’re subscribed. Watch your inbox for TICA event picks.'
    ], 200);
  }
}
