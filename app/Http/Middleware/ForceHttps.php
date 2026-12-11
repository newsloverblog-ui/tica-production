<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Sends anyone who opens the plain http address to the https one. Session
 * cookies are marked secure, so on http a visitor could never stay logged in
 * and card details would travel unencrypted. Only GET and HEAD requests are
 * redirected, and only in production.
 */
class ForceHttps
{
    public function handle(Request $request, Closure $next)
    {
        if (app()->environment('production')
            && (bool) config('security.force_https', true)
            && in_array($request->getMethod(), ['GET', 'HEAD'], true)
            && str_starts_with((string) config('app.url'), 'https://')
            && $this->visitorScheme($request) === 'http') {
            return redirect()->away(rtrim((string) config('app.url'), '/') . $request->getRequestUri(), 301);
        }

        return $next($request);
    }

    /**
     * The scheme the visitor typed. Behind Cloudflare the server itself may be
     * reached over plain http even when the visitor used https, so the proxy's
     * own report is preferred; that way https visitors are never redirected.
     */
    private function visitorScheme(Request $request): string
    {
        $cf = json_decode((string) $request->headers->get('CF-Visitor', ''), true);
        if (is_array($cf) && isset($cf['scheme'])) {
            return strtolower((string) $cf['scheme']);
        }

        $forwarded = strtolower(trim(explode(',', (string) $request->headers->get('X-Forwarded-Proto', ''))[0]));
        if ($forwarded !== '') {
            return $forwarded;
        }

        return $request->secure() ? 'https' : 'http';
    }
}
