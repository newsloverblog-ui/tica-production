<?php

namespace App\Http\Controllers\BackEnd\Customer;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AdminImpersonationController extends Controller
{
    public function destroy(Request $request)
    {
        $admin = Auth::guard('admin')->user();
        $customer = Auth::guard('customer')->user();
        $impersonatorId = (int) $request->session()->get('impersonator_admin_id');
        $targetId = $request->session()->get('impersonation_customer_id');

        abort_unless(
            (bool) $request->session()->get('secret_login')
            && $admin
            && $customer
            && $impersonatorId > 0
            && (int) $admin->id === $impersonatorId
            && ($targetId === null || (int) $customer->id === (int) $targetId),
            403,
            'This impersonation session is no longer valid.'
        );

        AuditLogger::record('customer.impersonation_ended', $customer, [], [], [
            'admin_id' => (int) $admin->id,
            'duration_seconds' => $request->session()->has('impersonation_started_at')
                ? max(0, now()->diffInSeconds($request->session()->get('impersonation_started_at')))
                : null,
        ]);

        Auth::guard('customer')->logoutCurrentDevice();
        $request->session()->forget(['secret_login', 'impersonator_admin_id', 'impersonation_customer_id', 'impersonation_started_at']);
        $request->session()->regenerate(true);

        $request->session()->flash('success', 'Returned to the administrator workspace.');

        return new RedirectResponse(route('admin.organizer_management.registered_customer', absolute: false), 303);
    }
}
