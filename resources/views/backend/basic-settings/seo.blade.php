@extends('backend.layout')

{{-- this style will be applied when the direction of language is right-to-left --}}
@includeIf('backend.partials.rtl-style')

@section('content')
    <div class="page-header">
        <h4 class="page-title">{{ __('SEO settings') }}</h4>
        <ul class="breadcrumbs">
            <li class="nav-home">
                <a href="{{ route('admin.dashboard') }}">
                    <i class="flaticon-home"></i>
                </a>
            </li>
            <li class="separator">
                <i class="flaticon-right-arrow"></i>
            </li>
            <li class="nav-item">
                <a href="#">{{ __('Basic Settings') }}</a>
            </li>
            <li class="separator">
                <i class="flaticon-right-arrow"></i>
            </li>
            <li class="nav-item">
                    <a href="#">{{ __('SEO settings') }}</a>
            </li>
        </ul>
    </div>

    <div class="row">
        <div class="col-md-12">
            <div class="card">
                <form action="{{ route('admin.basic_settings.update_seo', ['language' => $language->code]) }}"
                    method="post">
                    @csrf
                    <div class="card-header">
                        <div class="row">
                            <div class="col-lg-10">
                                <div class="card-title">{{ __('Page metadata') }}</div>
                                <p class="mt-2 mb-0">
                                    {{ __('Separate keywords with commas. Leave a description blank to use the page default.') }}
                                    <a href="{{ route('admin.tica.website', ['tab' => 'seo']) }}">{{ __('Edit social sharing and indexing settings') }}</a>
                                </p>
                            </div>

                            <div class="col-lg-2">
                                @includeIf('backend.partials.languages', ['selectedLanguage' => $language->code])
                            </div>
                        </div>
                    </div>

                    <div class="card-body">
                        @if ($language->is_default)
                            <div class="form-group">
                                <label for="seo-homepage-title">{{ __('Homepage title') }}</label>
                                <input class="form-control" id="seo-homepage-title" name="homepage_title" value="{{ old('homepage_title', $homepageTitle) }}" maxlength="70" required aria-describedby="seo-title-help">
                                <small id="seo-title-help" class="form-text">{{ __('Used in the browser tab and homepage link previews.') }}</small>
                                @error('homepage_title')<p class="text-danger mt-2">{{ $message }}</p>@enderror
                            </div>
                        @endif
                        <div class="row">
                            <div class="col-lg-6">
                                <div class="form-group">
                                    <label for="seo-meta_keyword_home">{{ __('Meta Keywords For Home Page') }}</label>
                                    <input class="form-control" id="seo-meta_keyword_home" name="meta_keyword_home"
                                        value="{{ old('meta_keyword_home', $data?->meta_keyword_home) }}"
                                        placeholder="{{ __('Enter Meta Keywords') }}" maxlength="2000">
                                </div>

                                <div class="form-group">
                                    <label for="seo-meta_description_home">{{ __('Meta Description For Home Page') }}</label>
                                    <textarea class="form-control" id="seo-meta_description_home" name="meta_description_home" rows="5" maxlength="2000"
                                        placeholder="{{ __('Enter Meta Description') }}">{{ old('meta_description_home', $data?->meta_description_home) }}</textarea>
                                </div>
                            </div>

                            <div class="col-lg-6">
                                <div class="form-group">
                                    <label for="seo-meta_keyword_event">{{ __('Meta Keywords For Events Page') }}</label>
                                    <input class="form-control" id="seo-meta_keyword_event" name="meta_keyword_event"
                                        value="{{ old('meta_keyword_event', $data?->meta_keyword_event) }}"
                                        placeholder="{{ __('Enter Meta Keywords') }}" maxlength="2000">
                                </div>

                                <div class="form-group">
                                    <label for="seo-meta_description_event">{{ __('Meta Description For Events Page') }}</label>
                                    <textarea class="form-control" id="seo-meta_description_event" name="meta_description_event" rows="5" maxlength="2000"
                                        placeholder="{{ __('Enter Meta Description') }}">{{ old('meta_description_event', $data?->meta_description_event) }}</textarea>
                                </div>
                            </div>

                            <div class="col-lg-6">
                                <div class="form-group">
                                    <label for="seo-meta_keyword_organizer">{{ __('Meta Keywords For Organizer Page') }}</label>
                                    <input class="form-control" id="seo-meta_keyword_organizer" name="meta_keyword_organizer"
                                        value="{{ old('meta_keyword_organizer', $data?->meta_keyword_organizer) }}"
                                        placeholder="{{ __('Enter Meta Keywords') }}" maxlength="2000">
                                </div>

                                <div class="form-group">
                                    <label for="seo-meta_description_organizer">{{ __('Meta Description For Organizer Page') }}</label>
                                    <textarea class="form-control" id="seo-meta_description_organizer" name="meta_description_organizer" rows="5" maxlength="2000"
                                        placeholder="{{ __('Enter Meta Description') }}">{{ old('meta_description_organizer', $data?->meta_description_organizer) }}</textarea>
                                </div>
                            </div>

                            <div class="col-lg-6">
                                <div class="form-group">
                                    <label for="seo-meta_keyword_shop">{{ __('Meta Keywords For Shop Page') }}</label>
                                    <input class="form-control" id="seo-meta_keyword_shop" name="meta_keyword_shop"
                                        value="{{ old('meta_keyword_shop', $data?->meta_keyword_shop) }}"
                                        placeholder="{{ __('Enter Meta Keywords') }}" maxlength="2000">
                                </div>

                                <div class="form-group">
                                    <label for="seo-meta_description_shop">{{ __('Meta Description For Shop Page') }}</label>
                                    <textarea class="form-control" id="seo-meta_description_shop" name="meta_description_shop" rows="5" maxlength="2000"
                                        placeholder="{{ __('Enter Meta Description') }}">{{ old('meta_description_shop', $data?->meta_description_shop) }}</textarea>
                                </div>
                            </div>

                            <div class="col-lg-6">
                                <div class="form-group">
                                    <label for="seo-meta_keyword_blog">{{ __('Meta Keywords For Blog Page') }}</label>
                                    <input class="form-control" id="seo-meta_keyword_blog" name="meta_keyword_blog"
                                        value="{{ old('meta_keyword_blog', $data?->meta_keyword_blog) }}"
                                        placeholder="{{ __('Enter Meta Keywords') }}" maxlength="2000">
                                </div>

                                <div class="form-group">
                                    <label for="seo-meta_description_blog">{{ __('Meta Description For Blog Page') }}</label>
                                    <textarea class="form-control" id="seo-meta_description_blog" name="meta_description_blog" rows="5" maxlength="2000"
                                        placeholder="{{ __('Enter Meta Description') }}">{{ old('meta_description_blog', $data?->meta_description_blog) }}</textarea>
                                </div>
                            </div>

                            <div class="col-lg-6">
                                <div class="form-group">
                                    <label for="seo-meta_keyword_faq">{{ __('Meta Keywords For FAQ Page') }}</label>
                                    <input class="form-control" id="seo-meta_keyword_faq" name="meta_keyword_faq"
                                        value="{{ old('meta_keyword_faq', $data?->meta_keyword_faq) }}"
                                        placeholder="{{ __('Enter Meta Keywords') }}" maxlength="2000">
                                </div>

                                <div class="form-group">
                                    <label for="seo-meta_description_faq">{{ __('Meta Description For FAQ Page') }}</label>
                                    <textarea class="form-control" id="seo-meta_description_faq" name="meta_description_faq" rows="5" maxlength="2000"
                                        placeholder="{{ __('Enter Meta Description') }}">{{ old('meta_description_faq', $data?->meta_description_faq) }}</textarea>
                                </div>
                            </div>

                            <div class="col-lg-6">
                                <div class="form-group">
                                    <label for="seo-meta_keyword_contact">{{ __('Meta Keywords For Contact Page') }}</label>
                                    <input class="form-control" id="seo-meta_keyword_contact" name="meta_keyword_contact"
                                        value="{{ old('meta_keyword_contact', $data?->meta_keyword_contact) }}"
                                        placeholder="{{ __('Enter Meta Keywords') }}" maxlength="2000">
                                </div>

                                <div class="form-group">
                                    <label for="seo-meta_description_contact">{{ __('Meta Description For Contact Page') }}</label>
                                    <textarea class="form-control" id="seo-meta_description_contact" name="meta_description_contact" rows="5" maxlength="2000"
                                        placeholder="{{ __('Enter Meta Description') }}">{{ old('meta_description_contact', $data?->meta_description_contact) }}</textarea>
                                </div>
                            </div>

                            <div class="col-lg-6">
                                <div class="form-group">
                                    <label for="seo-meta_keyword_about">{{ __('Meta Keywords For About Us Page') }}</label>
                                    <input class="form-control" id="seo-meta_keyword_about" name="meta_keyword_about"
                                        value="{{ old('meta_keyword_about', $data?->meta_keyword_about) }}"
                                        placeholder="{{ __('Enter Meta Keywords') }}" maxlength="2000">
                                </div>

                                <div class="form-group">
                                    <label for="seo-meta_description_about">{{ __('Meta Description For About Us Page') }}</label>
                                    <textarea class="form-control" id="seo-meta_description_about" name="meta_description_about" rows="5" maxlength="2000"
                                        placeholder="{{ __('Enter Meta Description') }}">{{ old('meta_description_about', $data?->meta_description_about) }}</textarea>
                                </div>
                            </div>

                            <div class="col-lg-6">
                                <div class="form-group">
                                    <label for="seo-meta_keyword_customer_login">{{ __('Meta Keywords For Customer Login Page') }}</label>
                                    <input class="form-control" id="seo-meta_keyword_customer_login" name="meta_keyword_customer_login"
                                        value="{{ old('meta_keyword_customer_login', $data?->meta_keyword_customer_login) }}"
                                        placeholder="{{ __('Enter Meta Keywords') }}" maxlength="2000">
                                </div>

                                <div class="form-group">
                                    <label for="seo-meta_description_customer_login">{{ __('Meta Description For Customer Login Page') }}</label>
                                    <textarea class="form-control" id="seo-meta_description_customer_login" name="meta_description_customer_login" rows="5" maxlength="2000"
                                        placeholder="{{ __('Enter Meta Description') }}">{{ old('meta_description_customer_login', $data?->meta_description_customer_login) }}</textarea>
                                </div>
                            </div>

                            <div class="col-lg-6">
                                <div class="form-group">
                                    <label for="seo-meta_keyword_customer_signup">{{ __('Meta Keywords For Customer Signup Page') }}</label>
                                    <input class="form-control" id="seo-meta_keyword_customer_signup" name="meta_keyword_customer_signup"
                                        value="{{ old('meta_keyword_customer_signup', $data?->meta_keyword_customer_signup) }}"
                                        placeholder="{{ __('Enter Meta Keywords') }}" maxlength="2000">
                                </div>

                                <div class="form-group">
                                    <label for="seo-meta_description_customer_signup">{{ __('Meta Description For Customer Signup Page') }}</label>
                                    <textarea class="form-control" id="seo-meta_description_customer_signup" name="meta_description_customer_signup" rows="5" maxlength="2000"
                                        placeholder="{{ __('Enter Meta Description') }}">{{ old('meta_description_customer_signup', $data?->meta_description_customer_signup) }}</textarea>
                                </div>
                            </div>

                            <div class="col-lg-6">
                                <div class="form-group">
                                    <label for="seo-meta_keyword_organizer_login">{{ __('Meta Keywords For Organizer Login Page') }}</label>
                                    <input class="form-control" id="seo-meta_keyword_organizer_login" name="meta_keyword_organizer_login"
                                        value="{{ old('meta_keyword_organizer_login', $data?->meta_keyword_organizer_login) }}"
                                        placeholder="{{ __('Enter Meta Keywords') }}" maxlength="2000">
                                </div>

                                <div class="form-group">
                                    <label for="seo-meta_description_organizer_login">{{ __('Meta Description For Organizer Login Page') }}</label>
                                    <textarea class="form-control" id="seo-meta_description_organizer_login" name="meta_description_organizer_login" rows="5" maxlength="2000"
                                        placeholder="{{ __('Enter Meta Description') }}">{{ old('meta_description_organizer_login', $data?->meta_description_organizer_login) }}</textarea>
                                </div>
                            </div>

                            <div class="col-lg-6">
                                <div class="form-group">
                                    <label for="seo-meta_keyword_organizer_signup">{{ __('Meta Keywords For Organizer Signup Page') }}</label>
                                    <input class="form-control" id="seo-meta_keyword_organizer_signup" name="meta_keyword_organizer_signup"
                                        value="{{ old('meta_keyword_organizer_signup', $data?->meta_keyword_organizer_signup) }}"
                                        placeholder="{{ __('Enter Meta Keywords') }}" maxlength="2000">
                                </div>

                                <div class="form-group">
                                    <label for="seo-meta_description_organizer_signup">{{ __('Meta Description For Organizer Signup Page') }}</label>
                                    <textarea class="form-control" id="seo-meta_description_organizer_signup" name="meta_description_organizer_signup" rows="5" maxlength="2000"
                                        placeholder="{{ __('Enter Meta Description') }}">{{ old('meta_description_organizer_signup', $data?->meta_description_organizer_signup) }}</textarea>
                                </div>
                            </div>

                            <div class="col-lg-6">
                                <div class="form-group">
                                    <label for="seo-meta_keyword_customer_forget_password">{{ __('Meta Keywords For Customer Forget Password Page') }}</label>
                                    <input class="form-control" id="seo-meta_keyword_customer_forget_password" name="meta_keyword_customer_forget_password"
                                        value="{{ old('meta_keyword_customer_forget_password', $data?->meta_keyword_customer_forget_password) }}"
                                        placeholder="{{ __('Enter Meta Keywords') }}" maxlength="2000">
                                </div>

                                <div class="form-group">
                                    <label for="seo-meta_description_customer_forget_password">{{ __('Meta Description For Customer Forget Password Page') }}</label>
                                    <textarea class="form-control" id="seo-meta_description_customer_forget_password" name="meta_description_customer_forget_password" rows="5" maxlength="2000"
                                        placeholder="{{ __('Enter Meta Description') }}">{{ old('meta_description_customer_forget_password', $data?->meta_description_customer_forget_password) }}</textarea>
                                </div>
                            </div>

                            <div class="col-lg-6">
                                <div class="form-group">
                                    <label for="seo-meta_keyword_organizer_forget_password">{{ __('Meta Keywords For Organizer Forget Password Page') }}</label>
                                    <input class="form-control" id="seo-meta_keyword_organizer_forget_password" name="meta_keyword_organizer_forget_password"
                                        value="{{ old('meta_keyword_organizer_forget_password', $data?->meta_keyword_organizer_forget_password) }}"
                                        placeholder="{{ __('Enter Meta Keywords') }}" maxlength="2000">
                                </div>

                                <div class="form-group">
                                    <label for="seo-meta_description_organizer_forget_password">{{ __('Meta Description For Organizer Forget Password Page') }}</label>
                                    <textarea class="form-control" id="seo-meta_description_organizer_forget_password" name="meta_description_organizer_forget_password" rows="5" maxlength="2000"
                                        placeholder="{{ __('Enter Meta Description') }}">{{ old('meta_description_organizer_forget_password', $data?->meta_description_organizer_forget_password) }}</textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card-footer">
                        <div class="row">
                            <div class="col-12 text-center">
                                <button type="submit" class="btn btn-success">
                                    {{ __('Save SEO settings') }}
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
