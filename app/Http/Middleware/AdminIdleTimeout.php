<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Signs an admin out after a period without activity (30 minutes unless
 * ADMIN_IDLE_MINUTES says otherwise), so an admin screen left open on a shared
 * or lost computer does not stay usable. Customers and organisers keep the
 * normal session length.
 */
class AdminIdleTimeout
{
    private const KEY = 'admin_last_activity_at';

    public function handle(Request $request, Closure $next)
    {
        if (!$request->hasSession() || !Auth::guard('admin')->check()) {
            return $next($request);
        }

        $limit = max(5, (int) config('session.admin_idle_minutes', 30)) * 60;
        $last = (int) $request->session()->get(self::KEY, 0);
        $now = now()->timestamp;

        if ($last > 0 && ($now - $last) > $limit) {
            Auth::guard('admin')->logout();
            $request->session()->forget(self::KEY);
            $request->session()->regenerate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['message' => 'You were signed out after a period of inactivity. Please log in again.'], 401);
            }

            return redirect()->route('admin.login')
                ->with('warning', 'You were signed out after a period of inactivity. Please log in again.');
        }

        $request->session()->put(self::KEY, $now);

        return $next($request);
    }
}
