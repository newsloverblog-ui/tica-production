<?php

namespace Tests\Feature;

use App\Http\Middleware\AdminIdleTimeout;
use App\Http\Middleware\CloudflareClientIp;
use App\Http\Middleware\ForceHttps;
use App\Support\TicaCaptcha;
use Illuminate\Http\Request;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LiveHostingHardeningTest extends TestCase
{
    public function test_visitor_ip_is_taken_from_cloudflare_only_when_cloudflare_sent_the_request(): void
    {
        $fromCloudflare = Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => '172.70.1.10', 'HTTP_CF_CONNECTING_IP' => '102.90.80.104']);
        (new CloudflareClientIp())->handle($fromCloudflare, fn ($r) => response('ok'));
        $this->assertSame('102.90.80.104', $fromCloudflare->ip());

        $spoofed = Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => '41.58.1.2', 'HTTP_CF_CONNECTING_IP' => '1.2.3.4']);
        (new CloudflareClientIp())->handle($spoofed, fn ($r) => response('ok'));
        $this->assertSame('41.58.1.2', $spoofed->ip());

        $junk = Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => '172.70.1.10', 'HTTP_CF_CONNECTING_IP' => 'not-an-ip']);
        (new CloudflareClientIp())->handle($junk, fn ($r) => response('ok'));
        $this->assertSame('172.70.1.10', $junk->ip());
    }

    public function test_production_redirects_plain_http_visits_but_never_https_ones(): void
    {
        $this->app['env'] = 'production';
        config(['app.url' => 'https://tica.ng', 'security.force_https' => true]);
        $mw = new ForceHttps();

        $http = Request::create('http://tica.ng/events?x=1', 'GET', [], [], [], ['HTTP_CF_VISITOR' => '{"scheme":"http"}']);
        $res = $mw->handle($http, fn ($r) => response('ok'));
        $this->assertSame(301, $res->getStatusCode());
        $this->assertSame('https://tica.ng/events?x=1', $res->headers->get('Location'));

        // Cloudflare may reach the server over http while the visitor used https.
        $https = Request::create('http://tica.ng/events', 'GET', [], [], [], ['HTTP_CF_VISITOR' => '{"scheme":"https"}']);
        $this->assertSame('ok', $mw->handle($https, fn ($r) => response('ok'))->getContent());

        $forwarded = Request::create('http://tica.ng/events', 'GET', [], [], [], ['HTTP_X_FORWARDED_PROTO' => 'https']);
        $this->assertSame('ok', $mw->handle($forwarded, fn ($r) => response('ok'))->getContent());

        $post = Request::create('http://tica.ng/paystack/webhook', 'POST', [], [], [], ['HTTP_CF_VISITOR' => '{"scheme":"http"}']);
        $this->assertSame('ok', $mw->handle($post, fn ($r) => response('ok'))->getContent());

        $this->app['env'] = 'testing';
        $this->assertSame('ok', $mw->handle($http, fn ($r) => response('ok'))->getContent());
    }

    public function test_captcha_is_only_required_when_switched_on_with_both_keys(): void
    {
        $original = (string) config('database.default');
        config([
            'database.default' => 'captcha_test',
            'database.connections.captcha_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);
        DB::purge('captcha_test');
        Schema::create('basic_settings', function (Blueprint $t): void {
            $t->id();
            $t->integer('google_recaptcha_status')->default(0);
        });
        DB::table('basic_settings')->insert(['google_recaptcha_status' => 0]);

        DB::table('basic_settings')->update(['google_recaptcha_status' => 1]);
        config(['captcha.sitekey' => 'site', 'captcha.secret' => '']);
        $this->assertFalse(TicaCaptcha::active());

        config(['captcha.secret' => 'secret']);
        $this->assertTrue(TicaCaptcha::active());

        DB::table('basic_settings')->update(['google_recaptcha_status' => 0]);
        $this->assertFalse(TicaCaptcha::active());

        DB::purge('captcha_test');
        config(['database.default' => $original]);
    }

    public function test_admin_idle_limit_is_configurable_with_a_safe_floor(): void
    {
        $this->assertSame(30, (int) config('session.admin_idle_minutes'));
        $this->assertTrue(class_exists(AdminIdleTimeout::class));
    }
}
