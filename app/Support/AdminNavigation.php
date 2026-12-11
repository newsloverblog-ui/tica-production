<?php

namespace App\Support;

use App\Http\Middleware\OperationsEnabled;
use App\Models\Admin;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * One map of every admin destination, shared by the sidebar and the
 * Settings control center.
 *
 * Visibility is read from each route's own `permission:` middleware, so a
 * link is only shown when the admin can actually open it. Super-admin-only
 * pages (integrations) are flagged explicitly because their controllers
 * enforce that in code rather than middleware.
 */
class AdminNavigation
{
    /** @var array<string, bool> */
    private array $allowed = [];

    public function __construct(private ?Admin $admin = null, private ?string $languageCode = null)
    {
        $this->admin ??= Auth::guard('admin')->user();
    }

    public function isSuperAdmin(): bool
    {
        return $this->admin !== null && is_null($this->admin->role_id);
    }

    /** Whether the current admin may open the named GET route. */
    public function canOpen(string $routeName, bool $superOnly = false): bool
    {
        $key = $routeName.($superOnly ? '#super' : '');
        if (array_key_exists($key, $this->allowed)) {
            return $this->allowed[$key];
        }
        if (!$this->admin || !Route::has($routeName)) {
            return $this->allowed[$key] = false;
        }
        if (!OperationsEnabled::enabled() && Str::is(OperationsEnabled::ROUTES, $routeName)) {
            return $this->allowed[$key] = false;
        }
        if ($superOnly) {
            return $this->allowed[$key] = $this->isSuperAdmin();
        }

        $needed = [];
        foreach (Route::getRoutes()->getByName($routeName)->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'permission:')) {
                $needed[] = array_values(array_filter(explode(',', substr($middleware, 11))));
            }
        }

        foreach ($needed as $anyOf) {
            if ($anyOf !== [] && !$this->admin->hasPermission(...$anyOf)) {
                return $this->allowed[$key] = false;
            }
        }

        return $this->allowed[$key] = true;
    }

    /**
     * Sidebar: short groups of everyday work. Settings live in the control
     * center, so the sidebar ends with a single Settings link.
     *
     * @return array<int, array{label: ?string, items: array<int, array>}>
     */
    public function sidebar(): array
    {
        $groups = [
            ['label' => null, 'items' => [
                $this->link('dashboard', 'Dashboard', 'fa-chart-pie', 'admin.dashboard'),
            ]],
            ['label' => 'Events and sales', 'items' => [
                $this->menu('event-management', 'Events', 'fa-calendar-alt', [
                    $this->link('event-create', 'Create event', null, 'admin.event_builder'),
                    $this->link('event-all', 'All events', null, 'admin.event_management.event', ['language' => true], [
                        'admin.event_management.event', 'admin.event_management.edit_event', 'admin.event_builder.edit',
                        'admin.event.ticket', 'admin.event.add.ticket', 'admin.event.edit.ticket', 'admin.choose-event-type', 'add.event.event',
                    ]),
                    $this->link('event-forms', 'Registration forms', null, 'admin.registration_forms.index', [], ['admin.registration_forms.*']),
                    $this->link('event-categories', 'Categories', null, 'admin.event_management.categories', ['language' => true]),
                ]),
                $this->link('tickets', 'Ticket management', 'fa-ticket-alt', 'admin.advanced_tickets.index', [], ['admin.advanced_tickets.*']),
                $this->link('orders', 'Orders and bookings', 'fa-clipboard-list', 'admin.event.booking', [], [
                    'admin.event.booking', 'admin.event_booking.details', 'admin.event_booking.report',
                ]),
                $this->menu('tica-promotions', 'Promotions', 'fa-bullhorn', [
                    $this->link('promo-plans', 'Plans & pricing', null, 'admin.advertise.tica_promotions', [], ['admin.advertise.tica_promotions*']),
                    $this->link('promo-coupons', 'Coupons', null, 'admin.event_management.coupons'),
                ]),
            ]],
            ['label' => 'Money', 'items' => [
                $this->menu('withdraw_method', 'Payouts', 'fa-wallet', [
                    $this->link('payout-requests', 'Payout requests', null, 'admin.withdraw.withdraw_request', ['language' => true], [
                        'admin.withdraw.withdraw_request', 'admin.withdraw.review',
                    ]),
                    $this->link('payout-accounts', 'Payout accounts', null, 'admin.payout_accounts.index', [], ['admin.payout_accounts.*']),
                ]),
                $this->menu('finance', 'Finance', 'fa-chart-line', [
                    $this->link('fin-transactions', 'Transactions', null, 'admin.transcation'),
                    $this->link('fin-funnel', 'Checkout analytics', null, 'admin.funnel_analytics.index', [], ['admin.funnel_analytics.*']),
                    $this->link('fin-payments', 'Payment reconciliation', null, 'admin.payment_reconciliation.index', [], ['admin.payment_reconciliation.*']),
                    $this->link('fin-settlements', 'Settlement reconciliation', null, 'admin.settlement_reconciliation.index', [], ['admin.settlement_reconciliation.*']),
                    $this->link('fin-exports', 'Reconciliation exports', null, 'admin.reconciliation_exports.index', [], ['admin.reconciliation_exports.*']),
                ]),
            ]],
            ['label' => 'People', 'items' => [
                $this->link('organizers', 'Organizers', 'fa-user-tie', 'admin.organizer_management.registered_organizer', [], [
                    'admin.organizer_management.registered_organizer', 'admin.organizer_management.add_organizer',
                    'admin.organizer_management.organizer_details', 'admin.edit_management.organizer_edit',
                    'admin.organizer_management.organizer.change_password',
                ]),
                $this->link('customers', 'Customers', 'fa-users', 'admin.organizer_management.registered_customer', [], [
                    'admin.organizer_management.registered_customer', 'admin.customer_management.*', 'admin.organizer_management.add_customer',
                ]),
                $this->link('helpdesk', 'Help desk', 'fa-life-ring', 'admin.support_tickets', [], [
                    'admin.support_tickets', 'admin.support_tickets.*',
                ]),
            ]],
            ['label' => 'Audience', 'items' => [
                $this->link('subscribers', 'Subscribers', 'fa-user-friends', 'admin.audience.index', [], [
                    'admin.audience.index', 'admin.user_management.subscribers', 'admin.user_management.mail_for_subscribers',
                ]),
                $this->link('broadcast', 'Message everyone', 'fa-paper-plane', 'admin.broadcast.index', [], ['admin.broadcast.*']),
                $this->link('push-send', 'Push notifications', 'fa-bell', 'admin.user_management.push_notification.notification_for_visitors'),
            ]],
            ['label' => 'Website', 'items' => [
                $this->menu('tica_website', 'Website', 'fa-globe', [
                    $this->link('site-home', 'Home page', null, 'admin.tica.website', ['tab' => 'home']),
                    $this->link('site-menu', 'Menu', null, 'admin.tica.website', ['tab' => 'menu']),
                    $this->link('site-footer', 'Footer', null, 'admin.tica.website', ['tab' => 'footer']),
                    $this->link('site-contact', 'Contact details', null, 'admin.tica.website', ['tab' => 'contact']),
                    $this->link('site-pages', 'Pages', null, 'admin.custom_pages', ['language' => true], ['admin.custom_pages', 'admin.custom_pages.*']),
                    $this->link('site-blog', 'Blog posts', null, 'admin.blog_management.blogs', ['language' => true], [
                        'admin.blog_management.blogs', 'admin.blog_management.create_blog', 'admin.blog_management.edit_blog',
                    ]),
                    $this->link('site-blog-cats', 'Blog categories', null, 'admin.blog_management.categories', ['language' => true]),
                    $this->link('site-faq', 'Questions (FAQ)', null, 'admin.faq_management', ['language' => true]),
                ]),
            ]],
            $this->systemGroup(),
        ];

        return $this->prune($groups);
    }

    /**
     * Control center: every setting in the product, grouped by what it
     * controls. Each entry is a direct link to the page that changes it.
     *
     * @return array<int, array{id: string, label: string, summary: string, icon: string, items: array<int, array>}>
     */
    public function controlCenter(): array
    {
        $groups = [
            ['id' => 'business', 'label' => 'Business and brand', 'icon' => 'fa-store',
                'summary' => 'Who you are, how you charge and how checkout behaves.', 'items' => [
                $this->setting('Platform settings', 'Fees, currency, checkout and event features', 'fa-sliders-h', 'admin.tica.platform'),
                $this->setting('Brand and contact', 'Logo, site name, contact details and time zone', 'fa-palette', 'admin.basic_settings.general_settings'),
                $this->setting('Tax and commission', 'Tax rate and the commission TICA keeps', 'fa-percent', 'admin.event_booking.settings.tax_commission'),
                $this->setting('Guest checkout', 'Let buyers check out without an account', 'fa-user-clock', 'admin.event_booking.settings.guest_checkout'),
                $this->setting('Promotion plans', 'Prices and placements for paid promotions', 'fa-bullhorn', 'admin.advertise.settings'),
            ]],
            ['id' => 'payments', 'label' => 'Payments and payouts', 'icon' => 'fa-credit-card',
                'summary' => 'How money comes in and how organizers get paid.', 'items' => [
                $this->setting('Integrations', 'Paystack, payouts, email, SMS, sign-in and storage', 'fa-plug', 'admin.integrations.index', [], true),
                $this->setting('Online payment methods', 'Card and bank providers shown at checkout', 'fa-credit-card', 'admin.payment_gateways.online_gateways'),
                $this->setting('Offline payment methods', 'Bank transfer and pay-at-venue instructions', 'fa-money-bill-wave', 'admin.payment_gateways.offline_gateways'),
                $this->setting('Payout methods', 'How organizers can receive their money', 'fa-university', 'admin.withdraw.payment_method', ['language' => true]),
            ]],
            ['id' => 'website', 'label' => 'Website', 'icon' => 'fa-globe',
                'summary' => 'What visitors see on the public site.', 'items' => [
                $this->setting('Home page', 'Hero, sections and featured content', 'fa-home', 'admin.tica.website', ['tab' => 'home']),
                $this->setting('Menu and footer', 'Navigation links and footer columns', 'fa-bars', 'admin.tica.website', ['tab' => 'menu']),
                $this->setting('Pages', 'About, policies and other custom pages', 'fa-file-alt', 'admin.custom_pages', ['language' => true]),
                $this->setting('Blog', 'Posts and categories', 'fa-newspaper', 'admin.blog_management.blogs', ['language' => true]),
                $this->setting('Questions (FAQ)', 'Answers shown on the help page', 'fa-question-circle', 'admin.faq_management', ['language' => true]),
                $this->setting('Search engines', 'Page titles and descriptions for Google', 'fa-search', 'admin.basic_settings.seo', ['language' => true]),
                $this->setting('Cookie notice', 'The cookie banner text and button', 'fa-cookie-bite', 'admin.basic_settings.cookie_alert'),
                $this->setting('Maintenance mode', 'Pause the public website while you work', 'fa-tools', 'admin.basic_settings.maintenance_mode'),
            ]],
            ['id' => 'messages', 'label' => 'Email and notifications', 'icon' => 'fa-envelope',
                'summary' => 'Every message TICA sends and where replies go.', 'items' => [
                $this->setting('Sending email', 'Mail server and the sender name buyers see', 'fa-paper-plane', 'admin.basic_settings.mail_from_admin'),
                $this->setting('Admin inbox', 'Where contact and help messages are delivered', 'fa-inbox', 'admin.basic_settings.mail_to_admin'),
                $this->setting('Email templates', 'Tickets, receipts, reminders and account emails', 'fa-envelope-open-text', 'admin.basic_settings.mail_templates'),
                $this->setting('Push notifications', 'Browser notification keys and sign-up', 'fa-bell', 'admin.user_management.push_notification.settings'),
                $this->setting('Help desk', 'Who can open tickets and how replies work', 'fa-life-ring', 'admin.support_ticket.setting'),
                $this->setting('Plugins', 'Analytics, chat and other site add-ons', 'fa-puzzle-piece', 'admin.basic_settings.plugins'),
            ]],
            ['id' => 'organizers', 'label' => 'Organizers', 'icon' => 'fa-user-tie',
                'summary' => 'Sign-up, approval and what organizers can do.', 'items' => [
                $this->setting('Organizer rules', 'Sign-up, approval and verification', 'fa-user-check', 'admin.organizer_management.settings'),
                $this->setting('Event categories', 'Categories organizers can choose from', 'fa-tags', 'admin.event_management.categories', ['language' => true]),
                $this->setting('Registration forms', 'Questions buyers answer at checkout', 'fa-clipboard-check', 'admin.registration_forms.index'),
            ]],
            ['id' => 'access', 'label' => 'Access and security', 'icon' => 'fa-user-shield',
                'summary' => 'Who can sign in to admin and what they can touch.', 'items' => [
                $this->setting('Admins', 'Admin accounts and who has access', 'fa-user-shield', 'admin.admin_management.registered_admins'),
                $this->setting('Roles and permissions', 'What each admin role can see and change', 'fa-key', 'admin.admin_management.role_permissions'),
                $this->setting('Audit trail', 'A record of every important admin change', 'fa-history', 'admin.audit_logs.index'),
                $this->setting('Gate scanner app', 'App name and icons for gate teams', 'fa-mobile-alt', 'admin.pwa.scanner'),
            ]],
            ['id' => 'language', 'label' => 'Language', 'icon' => 'fa-language',
                'summary' => 'Words used across the website and admin.', 'items' => [
                $this->setting('Languages', 'Website languages and translations', 'fa-language', 'admin.language_management'),
                $this->setting('Admin wording', 'Words and labels used inside admin', 'fa-spell-check', 'admin.edit_admin_keywords'),
            ]],
        ];

        $visible = [];
        foreach ($groups as $group) {
            $group['items'] = array_values(array_filter($group['items']));
            if ($group['items'] !== []) {
                $visible[] = $group;
            }
        }

        return $visible;
    }

    /** True when the admin can open at least one setting. */
    public function hasAnySetting(): bool
    {
        return $this->controlCenter() !== [];
    }

    /** Route patterns that belong to the control center, for highlighting Settings. */
    public static function settingsRoutes(): array
    {
        return [
            'admin.settings.index', 'admin.integrations.*', 'admin.payment_gateways.*', 'admin.tica.platform',
            'admin.basic_settings.*', 'admin.pwa*', 'admin.admin_management.*', 'admin.language_management*',
            'admin.edit_admin_keywords', 'admin.event_booking.settings.*', 'admin.withdraw.payment_method',
            'admin.withdraw_payment_method.*', 'admin.support_ticket.setting', 'admin.organizer_management.settings',
            'admin.user_management.push_notification.settings', 'admin.advertise.settings',
        ];
    }

    /**
     * Settings, plus Operations when it is switched on. With Settings alone
     * there is no heading: it sits at the foot of the menu under a thin rule.
     */
    private function systemGroup(): array
    {
        $operations = $this->menu('operations', 'Operations', 'fa-heartbeat', [
            $this->link('ops-incidents', 'Incidents', null, 'admin.operational_incidents.index', [], ['admin.operational_incidents.*']),
            $this->link('ops-webhooks', 'Webhook delivery', null, 'admin.webhook_operations.index', [], ['admin.webhook_operations.*']),
            $this->link('ops-audit', 'Audit trail', null, 'admin.audit_logs.index', [], ['admin.audit_logs.*']),
            $this->link('ops-exports', 'Operations exports', null, 'admin.operations_exports.index', [], ['admin.operations_exports.*']),
        ]);

        return $operations
            ? ['label' => 'System', 'items' => [$operations, $this->settingsLink()]]
            : ['label' => null, 'rule' => true, 'items' => [$this->settingsLink()]];
    }

    private function settingsLink(): ?array
    {
        if (!$this->canOpen('admin.settings.index') || !$this->hasAnySetting()) {
            return null;
        }

        return $this->link('settings', 'Settings', 'fa-cog', 'admin.settings.index', [], self::settingsRoutes());
    }

    private function link(string $id, string $label, ?string $icon, string $route, array $params = [], array $active = [], bool $superOnly = false): ?array
    {
        if (!$this->canOpen($route, $superOnly)) {
            return null;
        }

        $tab = $params['tab'] ?? null;

        return [
            'id' => $id,
            'label' => $label,
            'icon' => $icon,
            'url' => route($route, $this->params($params)),
            'active' => $active ?: [$route],
            'tab' => $tab,
        ];
    }

    private function menu(string $id, string $label, string $icon, array $children): ?array
    {
        $children = array_values(array_filter($children));
        if ($children === []) {
            return null;
        }

        return ['id' => $id, 'label' => $label, 'icon' => $icon, 'children' => $children];
    }

    private function setting(string $label, string $summary, string $icon, string $route, array $params = [], bool $superOnly = false): ?array
    {
        if (!$this->canOpen($route, $superOnly)) {
            return null;
        }

        return [
            'label' => $label,
            'summary' => $summary,
            'icon' => $icon,
            'url' => route($route, $this->params($params)),
        ];
    }

    private function params(array $params): array
    {
        if (($params['language'] ?? false) === true) {
            $params['language'] = $this->languageCode ?? 'en';
        }

        return $params;
    }

    private function prune(array $groups): array
    {
        $visible = [];
        foreach ($groups as $group) {
            $group['items'] = array_values(array_filter($group['items']));
            if ($group['items'] !== []) {
                $visible[] = $group;
            }
        }

        return $visible;
    }

    /** Whether a sidebar link matches the current request. */
    public static function isActive(array $item): bool
    {
        if (!request()->routeIs(...$item['active'])) {
            return false;
        }
        if ($item['tab'] !== null && request()->routeIs('admin.tica.website')) {
            return request('tab', 'home') === $item['tab'];
        }

        return true;
    }

    public static function isMenuActive(array $menu): bool
    {
        foreach ($menu['children'] as $child) {
            if (self::isActive($child)) {
                return true;
            }
        }

        return false;
    }
}
