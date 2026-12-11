<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Keeps the admin Operations pages switched off unless
 * config('tica.operations_enabled') is true. The routes stay registered so
 * links can still be built; they simply answer 404 while switched off.
 */
class OperationsEnabled
{
    /** Route names that belong to the Operations area. */
    public const ROUTES = [
        'admin.operational_incidents.*',
        'admin.webhook_operations.*',
        'admin.operations_exports.*',
        'admin.audit_logs.*',
    ];

    public static function enabled(): bool
    {
        return (bool) config('tica.operations_enabled', false);
    }

    public function handle(Request $request, Closure $next)
    {
        abort_unless(self::enabled(), 404);

        return $next($request);
    }
}
