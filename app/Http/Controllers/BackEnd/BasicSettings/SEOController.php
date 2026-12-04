<?php

namespace App\Http\Controllers\BackEnd\BasicSettings;

use App\Http\Controllers\Controller;
use App\Models\BasicSettings\SEO;
use App\Models\Language;
use Illuminate\Http\Request;

class SEOController extends Controller
{
  public function index(Request $request)
  {
    $language = $request->filled('language')
      ? Language::where('code', $request->query('language'))->firstOrFail()
      : Language::where('is_default', 1)->firstOrFail();
    $information['language'] = $language;

    // then, get the seo info of that language from db
    $information['data'] = SEO::where('language_id', $language->id)->first();

    // get all the languages from db
    $information['langs'] = Language::all();

    return view('backend.basic-settings.seo', $information);
  }

  public function update(Request $request)
  {
    $validated = $request->validate(['language' => ['required', 'string', 'exists:languages,code']]);
    $language = Language::where('code', $validated['language'])->firstOrFail();
    $fields = array_diff((new SEO())->getFillable(), ['language_id']);
    $metadata = $request->validate(array_fill_keys($fields, ['sometimes', 'nullable', 'string', 'max:2000']));

    SEO::updateOrCreate(['language_id' => $language->id], $metadata);

    return redirect()->route('admin.basic_settings.seo', ['language' => $language->code])
      ->with('success', __('SEO settings saved.'));
  }
}
