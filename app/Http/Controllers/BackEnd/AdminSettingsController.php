<?php

namespace App\Http\Controllers\BackEnd;

use App\Http\Controllers\Controller;
use App\Support\AdminNavigation;
use App\Support\Integrations\IntegrationRegistry;
use App\Support\Integrations\Integrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Throwable;

class AdminSettingsController extends Controller
{
    public function index()
    {
        $language = DB::table('languages')->where('is_default', 1)->value('code');
        $nav = new AdminNavigation(null, $language);

        return view('backend.settings.index', [
            'groups' => $nav->controlCenter(),
            'status' => $this->status($nav),
        ]);
    }

    /**
     * Live switches shown at the top of the control center. Each one links
     * to the page that changes it. A status that cannot be read is skipped
     * rather than guessed.
     *
     * @return array<int, array{label: string, value: string, tone: string, url: ?string}>
     */
    private function status(AdminNavigation $nav): array
    {
        $items = [];

        try {
            $basic = DB::table('basic_settings')->first();
        } catch (Throwable) {
            $basic = null;
        }

        if ($basic) {
            $maintenance = (int) ($basic->maintenance_status ?? 0) === 1;
            $items[] = [
                'label' => 'Public website',
                'value' => $maintenance ? 'Paused for maintenance' : 'Live',
                'tone' => $maintenance ? 'warn' : 'ok',
                'url' => $this->url($nav, 'admin.basic_settings.maintenance_mode'),
            ];

            if (property_exists($basic, 'smtp_status')) {
                $smtp = (int) $basic->smtp_status === 1;
                $items[] = [
                    'label' => 'Email sending',
                    'value' => $smtp ? 'On' : 'Off',
                    'tone' => $smtp ? 'ok' : 'warn',
                    'url' => $this->url($nav, 'admin.basic_settings.mail_from_admin'),
                ];
            }

            if (property_exists($basic, 'event_guest_checkout_status')) {
                $guest = (int) $basic->event_guest_checkout_status === 1;
                $items[] = [
                    'label' => 'Guest checkout',
                    'value' => $guest ? 'On' : 'Off',
                    'tone' => $guest ? 'ok' : 'off',
                    'url' => $this->url($nav, 'admin.event_booking.settings.guest_checkout'),
                ];
            }
        }

        if ($nav->isSuperAdmin()) {
            try {
                $connected = 0;
                $attention = 0;
                foreach (array_keys(IntegrationRegistry::all()) as $key) {
                    $code = Integrations::describe($key)['status']['code'] ?? '';
                    if (in_array($code, ['connected', 'env'], true)) {
                        $connected++;
                    } elseif (in_array($code, ['failing', 'incomplete', 'untested', 'needs_reconfiguration'], true)) {
                        $attention++;
                    }
                }
                $items[] = [
                    'label' => 'Integrations',
                    'value' => $attention > 0
                        ? trans_choice(':count needs attention|:count need attention', $attention, ['count' => $attention])
                        : $connected.' connected',
                    'tone' => $attention > 0 ? 'warn' : 'ok',
                    'url' => $this->url($nav, 'admin.integrations.index', true),
                ];
            } catch (Throwable) {
                // Integration status is optional on this page.
            }
        }

        return $items;
    }

    private function url(AdminNavigation $nav, string $route, bool $superOnly = false): ?string
    {
        return Route::has($route) && $nav->canOpen($route, $superOnly) ? route($route) : null;
    }
}
