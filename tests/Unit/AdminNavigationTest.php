<?php

namespace Tests\Unit;

use App\Models\Admin;
use App\Models\RolePermission;
use App\Support\AdminNavigation;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AdminNavigationTest extends TestCase
{
    private function superAdmin(): Admin
    {
        $admin = new Admin();
        $admin->role_id = null;

        return $admin;
    }

    private function roleAdmin(array $permissions): Admin
    {
        $role = new RolePermission();
        $role->permissions = json_encode($permissions);
        $admin = new Admin();
        $admin->role_id = 7;
        $admin->setRelation('role', $role);

        return $admin;
    }

    private function urls(array $groups): array
    {
        $urls = [];
        foreach ($groups as $group) {
            foreach ($group['items'] as $item) {
                foreach ($item['children'] ?? [$item] as $link) {
                    $urls[] = $link['url'];
                }
            }
        }

        return $urls;
    }

    public function test_super_admin_sees_every_area_and_every_setting(): void
    {
        $nav = new AdminNavigation($this->superAdmin(), 'en');

        $labels = array_column($nav->sidebar(), 'label');
        $this->assertSame([null, 'Events and sales', 'Money', 'People', 'Audience', 'Website', null], $labels);
        $this->assertContains(route('admin.settings.index'), $this->urls($nav->sidebar()));

        $areas = array_column($nav->controlCenter(), 'label');
        $this->assertSame([
            'Business and brand', 'Payments and payouts', 'Website', 'Email and notifications',
            'Organizers', 'Access and security', 'Language',
        ], $areas);
        $this->assertContains(route('admin.integrations.index'), $this->urls($nav->controlCenter()));
    }

    public function test_every_destination_points_at_a_real_get_route(): void
    {
        $nav = new AdminNavigation($this->superAdmin(), 'en');
        $source = file_get_contents(app_path('Support/AdminNavigation.php'));
        preg_match_all("/'(admin\\.[a-z_.\\-]+)'/", $source, $matches);

        foreach (array_unique($matches[1]) as $name) {
            if (str_contains($name, '*')) {
                continue;
            }
            $this->assertTrue(Route::has($name), "Navigation names a route that does not exist: {$name}");
            $this->assertContains('GET', Route::getRoutes()->getByName($name)->methods(), $name);
        }

        foreach (array_merge($this->urls($nav->sidebar()), $this->urls($nav->controlCenter())) as $url) {
            $this->assertStringStartsWith(url('/admin'), $url);
        }
    }

    public function test_limited_role_only_sees_pages_it_can_open(): void
    {
        $nav = new AdminNavigation($this->roleAdmin(['Event Management', 'Language Management']), 'en');
        $sidebar = $this->urls($nav->sidebar());
        $settings = $this->urls($nav->controlCenter());

        $this->assertContains(route('admin.event_builder'), $sidebar);
        $this->assertNotContains(route('admin.transcation'), $sidebar);
        $this->assertNotContains(route('admin.withdraw.withdraw_request', ['language' => 'en']), $sidebar);
        $this->assertNotContains(route('admin.tica.website', ['tab' => 'home']), $sidebar, 'Website pages need Basic Settings.');

        $this->assertContains(route('admin.language_management'), $settings);
        $this->assertContains(route('admin.registration_forms.index'), $settings);
        $this->assertNotContains(route('admin.tica.platform'), $settings);
        $this->assertNotContains(route('admin.integrations.index'), $settings, 'Integrations are for the super admin only.');

        $this->assertTrue($nav->canOpen('admin.settings.index'));
        $this->assertContains(route('admin.settings.index'), $sidebar);
    }

    public function test_role_without_settings_gets_no_settings_link(): void
    {
        $nav = new AdminNavigation($this->roleAdmin(['Customer Management']), 'en');

        $this->assertSame([], $nav->controlCenter());
        $this->assertNotContains(route('admin.settings.index'), $this->urls($nav->sidebar()));
        $this->assertContains(route('admin.organizer_management.registered_customer'), $this->urls($nav->sidebar()));
    }

    public function test_settings_link_highlights_for_every_settings_page(): void
    {
        $routes = AdminNavigation::settingsRoutes();

        foreach (['admin.basic_settings.mail_templates', 'admin.payment_gateways.online_gateways', 'admin.pwa.scanner', 'admin.admin_management.role_permissions'] as $name) {
            $this->assertTrue(collect($routes)->contains(fn ($pattern) => \Illuminate\Support\Str::is($pattern, $name)), $name);
        }
    }

    public function test_operations_are_hidden_unless_switched_on(): void
    {
        config(['tica.operations_enabled' => false]);
        $nav = new AdminNavigation($this->superAdmin(), 'en');
        $urls = array_merge($this->urls($nav->sidebar()), $this->urls($nav->controlCenter()));

        $this->assertNotContains(route('admin.operational_incidents.index'), $urls);
        $this->assertNotContains(route('admin.audit_logs.index'), $urls);
        $this->assertNotContains('System', array_column($nav->sidebar(), 'label'));
        $this->assertContains(route('admin.settings.index'), $urls);

        foreach (['admin.operational_incidents.index', 'admin.webhook_operations.index', 'admin.audit_logs.index', 'admin.operations_exports.index'] as $name) {
            $this->assertContains('operations', Route::getRoutes()->getByName($name)->gatherMiddleware(), $name);
        }

        try {
            (new \App\Http\Middleware\OperationsEnabled())->handle(request(), fn () => response('ok'));
            $this->fail('Operations pages must answer 404 while switched off.');
        } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
            $this->addToAssertionCount(1);
        }

        config(['tica.operations_enabled' => true]);
        $nav = new AdminNavigation($this->superAdmin(), 'en');
        $this->assertSame('System', array_column($nav->sidebar(), 'label')[6]);
        $this->assertContains(route('admin.operational_incidents.index'), $this->urls($nav->sidebar()));
        $this->assertSame('ok', (new \App\Http\Middleware\OperationsEnabled())->handle(request(), fn () => response('ok'))->getContent());
    }
}
