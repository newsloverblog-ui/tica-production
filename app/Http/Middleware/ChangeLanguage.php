<?php

namespace App\Http\Middleware;

use App\Models\Language;
use App\Services\RuntimeDocumentStore;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;

class ChangeLanguage
{
  /**
   * Handle an incoming request.
   *
   * @param  \Illuminate\Http\Request  $request
   * @param  \Closure  $next
   * @return mixed
   */
  public function handle(Request $request, Closure $next)
  {
    if ($request->session()->has('lang')) {
      $locale = $request->session()->get('lang');
    }
    if (empty($locale)) {
      // set the default language as system locale
      $language = Language::where('is_default', 1)->first();
      $request->attributes->set(Language::class, $language);
      $languageCode = $language?->code ?: (string) config('app.fallback_locale', 'en');

      App::setLocale($languageCode);
    } else {
      // set the selected language as system locale
      $languageCode = trim((string) $locale);
      App::setLocale($languageCode);
    }
    app(RuntimeDocumentStore::class)->loadTranslations(
      $languageCode,
      resource_path('lang/' . $languageCode . '.json')
    );
    return $next($request);
  }
}
