<?php

namespace Tests\Unit;

use Tests\TestCase;

class AdminSidebarPresentationTest extends TestCase
{
    public function test_admin_account_menu_is_compact_accessible_and_has_a_resilient_avatar(): void
    {
        $sidebar = file_get_contents(resource_path('views/backend/partials/side-navbar.blade.php'));
        $css = file_get_contents(public_path('assets/tica-ui/css/admin-blend.css'));

        $this->assertStringContainsString('class="tica-admin-account{{', $sidebar);
        $this->assertStringContainsString('aria-label="{{ __(\'Open admin account menu\') }}"', $sidebar);
        $this->assertStringContainsString('class="tica-admin-account-avatar"', $sidebar);
        $this->assertStringContainsString("{{ \$adminInitials ?: 'TA' }}", $sidebar);
        $this->assertStringContainsString('onerror="this.remove()"', $sidebar);

        $this->assertStringContainsString('class="tica-admin-account-menu"', $sidebar);
        $this->assertStringContainsString('method="POST" action="{{ route(\'admin.logout\') }}"', $sidebar);
        $this->assertStringContainsString('class="tica-admin-sidebar-search"', $sidebar);
        $this->assertLessThan(
            strpos($sidebar, '<ul class="nav nav-primary">'),
            strpos($sidebar, 'class="tica-admin-sidebar-search"')
        );
        $this->assertStringContainsString('body.tica-admin .tica-admin-account>summary', $css);
        $this->assertStringContainsString('body.tica-admin .tica-admin-account-menu button:focus-visible', $css);
        $this->assertStringContainsString('@media(prefers-reduced-motion:reduce)', $css);
    }

    public function test_sidebar_uses_the_shared_event_builder_and_one_outline_icon_family(): void
    {
        $sidebar = file_get_contents(resource_path('views/backend/partials/side-navbar.blade.php'));
        $navigation = file_get_contents(app_path('Support/AdminNavigation.php'));

        $this->assertStringContainsString("'Create event', null, 'admin.event_builder')", $navigation);
        $this->assertStringNotContainsString("'admin.choose-event-type')", $navigation);
        $this->assertStringContainsString('<i class="fal {{ $item[\'icon\'] }}"', $sidebar);
        $this->assertStringNotContainsString('class="la ', $sidebar);
        $this->assertStringNotContainsString('class="fas ', $sidebar);
        $this->assertStringNotContainsString('class="fab ', $sidebar);
        $this->assertStringContainsString("['label' => 'Audience'", $navigation);
        $this->assertStringNotContainsString('System updates', $navigation);
    }

    public function test_sidebar_search_returns_direct_keyboard_accessible_destinations(): void
    {
        $sidebar = file_get_contents(resource_path('views/backend/partials/side-navbar.blade.php'));
        $script = file_get_contents(public_path('assets/admin/js/admin-main.js'));
        $css = file_get_contents(public_path('assets/tica-ui/css/admin-blend.css'));

        $this->assertStringContainsString('aria-controls="tica-admin-search-results"', $sidebar);
        $this->assertStringContainsString('role="listbox"', $sidebar);
        $this->assertStringContainsString('Admin navigation search: show direct destinations', $script);
        $this->assertStringContainsString("event.key === 'ArrowDown'", $script);
        $this->assertStringContainsString("event.key === 'Escape'", $script);
        $this->assertStringContainsString('.tica-admin-sidebar-search-results', $css);
    }

    public function test_settings_overview_is_inside_the_basic_settings_permission_boundary(): void
    {
        $route = app('router')->getRoutes()->getByName('admin.settings.index');
        $view = file_get_contents(resource_path('views/backend/settings/index.blade.php'));

        $this->assertNotNull($route);
        $this->assertContains('auth:admin', $route->gatherMiddleware());
        $permission = collect($route->gatherMiddleware())->first(fn ($m) => is_string($m) && str_starts_with($m, 'permission:'));
        $this->assertNotNull($permission, 'The control center must stay behind a permission check.');
        $this->assertContains('Basic Settings', explode(',', substr($permission, 11)));
        $navigation = file_get_contents(app_path('Support/AdminNavigation.php'));
        $this->assertStringContainsString("'label' => 'Business and brand'", $navigation);
        $this->assertStringContainsString("'label' => 'Payments and payouts'", $navigation);
        $this->assertStringContainsString("'label' => 'Access and security'", $navigation);
        $this->assertStringContainsString('@foreach ($groups as $group)', $view);
        $this->assertNull(app('router')->getRoutes()->getByName('admin.database.index'));
        $this->assertNull(app('router')->getRoutes()->getByName('admin.database.apply'));
        $this->assertStringNotContainsString('System updates', $view);
    }

    public function test_duplicate_admin_destinations_are_consolidated_into_management_hubs(): void
    {
        $sidebar = file_get_contents(resource_path('views/backend/partials/side-navbar.blade.php'));
        $bookings = file_get_contents(resource_path('views/backend/event/booking/index.blade.php'));
        $support = file_get_contents(resource_path('views/backend/support_ticket/index.blade.php'));
        $organizers = file_get_contents(resource_path('views/backend/end-user/organizer/index.blade.php'));
        $customers = file_get_contents(resource_path('views/backend/end-user/customer/index.blade.php'));

        $this->assertStringNotContainsString("route('admin.event.booking', ['status' =>", $sidebar);
        $this->assertStringNotContainsString("route('admin.support_tickets', ['status' =>", $sidebar);
        $this->assertStringNotContainsString("<span class=\"sub-item\">{{ __('Add Organizer') }}", $sidebar);
        $this->assertStringNotContainsString("<span class=\"sub-item\">{{ __('Add Customer') }}", $sidebar);
        $this->assertStringNotContainsString("<p>{{ __('Integrations') }}</p>", $sidebar);

        $this->assertStringContainsString('name="status"', $bookings);
        $this->assertStringContainsString("route('admin.event_booking.report')", $bookings);
        $this->assertStringContainsString('id="support-status"', $support);
        $this->assertStringContainsString("route('admin.support_ticket.setting')", $support);
        $this->assertStringContainsString("route('admin.organizer_management.settings')", $organizers);
        $this->assertStringContainsString("route('admin.organizer_management.add_organizer')", $organizers);
        $this->assertStringContainsString("route('admin.organizer_management.add_customer')", $customers);
    }
}
