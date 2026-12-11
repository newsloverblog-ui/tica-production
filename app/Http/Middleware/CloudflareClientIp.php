<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * On hosting behind Cloudflare (tica.ng), every request reaches the server
 * from one of Cloudflare's own addresses. Without this, all visitors would
 * share a handful of addresses, so one busy minute could rate-limit everyone
 * at log in or on the page they return to after paying.
 *
 * The visitor's address is taken from CF-Connecting-IP only when the request
 * really came from Cloudflare, so nobody can set it by adding the header
 * themselves. Elsewhere (Vercel, local) nothing changes.
 */
class CloudflareClientIp
{
    /** Cloudflare's published ranges: https://www.cloudflare.com/ips/ */
    private const RANGES = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
        '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
        '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
        '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    public function handle(Request $request, Closure $next)
    {
        $direct = (string) $request->server->get('REMOTE_ADDR', '');
        $visitor = trim((string) $request->headers->get('CF-Connecting-IP', ''));

        if ($direct !== '' && $visitor !== ''
            && filter_var($visitor, FILTER_VALIDATE_IP)
            && IpUtils::checkIp($direct, self::RANGES)) {
            $request->server->set('REMOTE_ADDR', $visitor);
        }

        return $next($request);
    }
}
