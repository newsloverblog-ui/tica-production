<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Google reCAPTCHA is checked only when an admin has switched it on and both
 * keys are filled in. With a key missing the widget cannot load or the check
 * cannot pass, and every log in and sign up would be refused.
 */
class TicaCaptcha
{
    public static function active(): bool
    {
        if ((int) DB::table('basic_settings')->value('google_recaptcha_status') !== 1) {
            return false;
        }

        return trim((string) config('captcha.sitekey')) !== ''
            && trim((string) config('captcha.secret')) !== '';
    }
}
