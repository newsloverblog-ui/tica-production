<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Event;
use App\Models\Organizer;
use App\Models\TicaPromotionEvent;
use App\Models\TicaPromotionCampaign;
use App\Models\TicaPromotionPlan;
use App\Services\TicaPromotionReport;
use App\Services\TicaPromotionService;
use App\Services\TicaPromotionNotificationService;
use App\Services\FinancialLedgerService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TicaPromotionPurchaseFlowTest extends TestCase
{
    private string $originalConnection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalConnection = (string) config('database.default');
        config([
            'database.default' => 'promotion_test',
            'database.connections.promotion_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false],
        ]);
        DB::purge('promotion_test');
        $this->schema();
    }

    protected function tearDown(): void
    {
        DB::purge('promotion_test');
        config(['database.default' => $this->originalConnection]);
        parent::tearDown();
    }

    public function test_package_price_is_server_controlled_payment_is_idempotent_and_capacity_is_enforced(): void
    {
        $organizer = Organizer::query()->create(['email' => 'org@example.test', 'username' => 'org', 'password' => 'hash', 'status' => 1, 'amount' => 1000]);
        $event = Event::query()->create(['organizer_id' => $organizer->id, 'status' => 1, 'is_featured' => 'no']);
        $plan = TicaPromotionPlan::query()->create([
            'name' => 'Featured Event', 'slug' => 'featured-event', 'placement' => 'featured_event', 'type' => 'featured_event',
            'description' => 'Featured placement', 'price' => 100, 'currency' => 'NGN', 'duration_days' => 7,
            'is_active' => true, 'status' => 'published', 'approval_required' => true, 'priority' => 100, 'max_concurrent' => 1,
        ]);
        $service = app(TicaPromotionService::class);
        $start = Carbon::tomorrow()->startOfDay();
        $first = $service->createCampaign($organizer->id, $event, $plan->id, $start, ['headline' => 'First']);
        $second = $service->createCampaign($organizer->id, $event, $plan->id, $start, ['headline' => 'Second']);

        $this->assertSame('100.00', $first->price);
        $paid = $service->payFromBalance($first->id, $organizer->id);
        $retried = $service->payFromBalance($first->id, $organizer->id);
        $this->assertSame($paid->payment_transaction_id, $retried->payment_transaction_id);
        $this->assertSame(1, DB::table('transactions')->count());
        $this->assertSame(900.0, (float) $organizer->fresh()->amount);
        $this->assertSame(90000, app(FinancialLedgerService::class)->balances($organizer->id)['available_minor']);
        $this->assertSame(2, DB::table('financial_ledger_transactions')->count(), 'One opening posting and one idempotent promotion purchase.');
        $this->assertSame(
            DB::table('financial_ledger_entries')->where('direction', 'debit')->sum('amount_minor'),
            DB::table('financial_ledger_entries')->where('direction', 'credit')->sum('amount_minor')
        );

        $this->expectException(ValidationException::class);
        $service->payFromBalance($second->id, $organizer->id);
    }

    public function test_admin_can_publish_several_packages_for_the_same_placement(): void
    {
        $admin = (new Admin())->forceFill(['id' => 1, 'status' => 1, 'password' => Hash::make('admin-test-password')]);
        $this->actingAs($admin, 'admin');
        $create = route('admin.advertise.tica_promotions.plan.store');
        $defaults = [
            'current_password' => 'admin-test-password', 'price' => '1200.50',
            'type' => 'featured_event', 'duration_days' => 7, 'priority' => 100, 'is_active' => '1',
        ];
        foreach (['Spotlight' => 'published', 'Amplify' => 'published', 'Draft package' => 'draft'] as $name => $status) {
            $this->post($create, $defaults + ['name' => $name, 'status' => $status])
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('admin.advertise.tica_promotions'));
        }
        $published = TicaPromotionPlan::query()->published()->orderBy('id')->get();
        $this->assertSame(['Spotlight', 'Amplify'], $published->pluck('name')->all());
        $this->assertCount(2, $published->pluck('placement')->unique());

        $organizer = Organizer::query()->create(['email' => 'org@example.test', 'username' => 'organizer', 'password' => 'hash', 'status' => 1, 'amount' => 0]);
        $event = Event::query()->create(['organizer_id' => $organizer->id, 'status' => 1, 'is_featured' => 'no']);
        foreach ($published as $plan) {
            $campaign = app(TicaPromotionService::class)->createCampaign($organizer->id, $event, $plan->id, now(), []);
            $this->assertSame('featured_event', $campaign->placement);
            $this->assertSame('1200.50', $campaign->price);
        }
        $this->assertSame(2, TicaPromotionCampaign::query()->forPlacement('featured_event')->count());
        $legacy = TicaPromotionCampaign::query()->oldest('id')->firstOrFail();
        $legacy->update(['placement' => $legacy->plan->placement]);
        $this->assertSame('featured_event', $legacy->effectivePlacement());
        $this->assertSame(2, TicaPromotionCampaign::query()->forPlacement('featured_event')->count());
    }

    public function test_package_delivers_all_selected_surfaces_and_preserves_custom_placements_for_existing_purchases(): void
    {
        $password = 'admin-test-password';
        $admin = (new Admin())->forceFill(['id' => 1, 'status' => 1, 'password' => Hash::make($password)]);
        $this->actingAs($admin, 'admin');
        $placements = ['featured_event', 'event_popup', 'custom:Newsletter feature'];
        $fields = ['name' => 'Event boost', 'status' => 'published', 'price' => 0, 'duration_days' => 7, 'current_password' => $password];
        $this->post(route('admin.advertise.tica_promotions.plan.store'), $fields + ['placements' => $placements])
            ->assertSessionHasNoErrors();
        $plan = TicaPromotionPlan::firstOrFail();
        $this->assertTrue($plan->approval_required);
        $this->assertSame($placements, $plan->includedPlacements());
        $this->assertSame('Newsletter feature', TicaPromotionPlan::placementLabel($placements[2]));

        $organizer = Organizer::create(['email' => 'test@example.test', 'username' => 'qa', 'password' => 'hash', 'status' => 1, 'amount' => 0]);
        $event = Event::create(['organizer_id' => $organizer->id, 'status' => 1, 'is_featured' => 'no']);
        $campaign = app(TicaPromotionService::class)->createCampaign($organizer->id, $event, $plan->id, now(), []);
        $this->assertSame('pending_review', $campaign->status);

        $this->post(route('admin.advertise.tica_promotions.plan', $plan), $fields + ['placements' => ['sponsored_event']])
            ->assertSessionHasNoErrors();
        $this->assertSame(['sponsored_event'], $plan->fresh()->includedPlacements());
        $this->assertSame($placements, $campaign->fresh()->includedPlacements());

        $campaign->update(['status' => 'active', 'approved_at' => now()]);
        foreach (['featured_event', 'event_popup', 'custom:Newsletter feature'] as $placement) {
            $this->assertTrue(TicaPromotionCampaign::query()->forPlacement($placement)->whereKey($campaign->id)->exists());
        }
        $this->assertFalse(TicaPromotionCampaign::query()->forPlacement('sponsored_event')->whereKey($campaign->id)->exists());
    }

    public function test_organizer_routes_create_and_open_checkout_for_the_selected_plan(): void
    {
        config(['services.paystack.secret' => 'sk_test_fixture']);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.paystack.co/transaction/initialize' => fn ($request) => Http::response([
                'status' => true,
                'data' => ['reference' => $request['reference'], 'authorization_url' => 'https://checkout.paystack.com/test-promotion'],
            ]),
            'https://api.paystack.co/transaction/verify/*' => Http::response([
                'status' => true,
                'data' => ['status' => 'success', 'id' => 240, 'amount' => 120050, 'currency' => 'NGN', 'customer' => ['email' => 'org@example.test']],
            ]),
        ]);
        $this->mock(TicaPromotionNotificationService::class, function ($notifications): void {
            $notifications->shouldReceive('send')->withArgs(fn ($campaign, $kind) => $kind === 'payment_confirmed')->once();
            $notifications->shouldReceive('send')->withArgs(fn ($campaign, $kind) => $kind === 'review_approve')->once();
        });
        $organizer = Organizer::query()->create(['email' => 'org@example.test', 'username' => 'org', 'password' => 'hash', 'status' => 1, 'amount' => 0]);
        $event = Event::query()->create(['organizer_id' => $organizer->id, 'status' => 1, 'is_featured' => 'no']);
        $plan = TicaPromotionPlan::query()->create([
            'name' => 'Spotlight', 'placement' => 'spotlight-test', 'type' => 'featured_event',
            'price' => '1200.50', 'currency' => 'NGN', 'duration_days' => 7,
            'is_active' => true, 'status' => 'published', 'approval_required' => true, 'priority' => 100,
        ]);
        $payload = ['event_id' => $event->id, 'plan_id' => $plan->id, 'starts_at' => now()->addDay()->toDateString(), 'price' => 1];
        $this->withSession(['lang' => 'en'])->postJson('/tica-api/organizer/promotions', $payload)->assertUnauthorized();
        $this->actingAs($organizer, 'organizer');
        $reservation = $this->postJson('/tica-api/organizer/promotions', $payload)->assertOk()->assertJsonPath('price', 1200.5);
        $campaignId = $reservation->json('id');
        $checkoutUrl = "/tica-api/organizer/promotions/{$campaignId}/checkout";
        $checkout = $this->postJson($checkoutUrl)->assertOk()
            ->assertJsonPath('authorization_url', 'https://checkout.paystack.com/test-promotion');
        $this->postJson($checkoutUrl)->assertOk()->assertJsonPath('reference', $checkout->json('reference'));
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['amount'] === 120050 && $request['metadata']['campaign_id'] === $campaignId);

        $other = Organizer::query()->create(['email' => 'other@example.test', 'username' => 'other', 'password' => 'hash', 'status' => 1, 'amount' => 0]);
        $this->actingAs($other, 'organizer')->postJson($checkoutUrl)->assertNotFound();
        $this->assertDatabaseHas('tica_promotion_campaigns', ['id' => $campaignId, 'plan_id' => $plan->id, 'status' => 'pending_payment']);

        $callback = route('tica.promotion.paystack.callback', ['reference' => $checkout->json('reference')]);
        $this->get($callback)->assertSessionHas('success')->assertRedirect('/dashboard/promote');
        $this->get($callback)->assertSessionHas('success');
        Http::assertSentCount(2);
        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseHas('tica_promotion_campaigns', ['id' => $campaignId, 'payment_status' => 'paid', 'status' => 'pending_review']);

        $admin = (new Admin())->forceFill(['id' => 1, 'status' => 1, 'password' => Hash::make('admin-test-password')]);
        $this->actingAs($admin, 'admin')->post(route('admin.advertise.tica_promotions.campaign', $campaignId), [
            'current_password' => 'admin-test-password', 'decision' => 'approve',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertDatabaseHas('tica_promotion_campaigns', ['id' => $campaignId, 'status' => 'scheduled']);
    }

    public function test_plan_report_filters_purchases_and_activity_by_date_package_and_currency(): void
    {
        $campaign = ['organizer_id' => 8, 'event_id' => 9, 'plan_id' => 12, 'status' => 'completed', 'payment_status' => 'paid', 'price' => 1200, 'currency' => 'NGN', 'paid_at' => '2026-11-12 18:30:00'];
        $selected = TicaPromotionCampaign::create($campaign);
        TicaPromotionCampaign::create(array_replace($campaign, ['plan_id' => 13]));
        TicaPromotionCampaign::create(array_replace($campaign, ['currency' => 'USD']));
        TicaPromotionCampaign::create(array_replace($campaign, ['paid_at' => '2026-11-06 18:30:00']));
        TicaPromotionCampaign::create(array_replace($campaign, ['payment_status' => 'refunded']));
        foreach ([
            ['click', 'NGN', 0, '2026-11-12 18:35:00'],
            ['conversion', 'NGN', 3600, '2026-11-12 20:00:00'],
            ['conversion', 'USD', 180, '2026-11-12 21:00:00'],
            ['conversion', 'NGN', 5000, '2026-11-13 00:00:00'],
        ] as [$type, $currency, $amount, $date]) {
            TicaPromotionEvent::create(['campaign_id' => $selected->id, 'event_type' => $type, 'currency' => $currency, 'amount' => $amount, 'occurred_at' => $date]);
        }

        $report = app(TicaPromotionReport::class)->summarize(['plan' => 12, 'from' => '2026-11-12', 'to' => '2026-11-12']);

        $this->assertSame(1200.0, $report['revenue']);
        $this->assertSame(1, $report['purchases']);
        $this->assertSame(2, $report['orders']);
        $this->assertSame(3600.0, $report['sales']);
        $this->assertSame(3.0, $report['roas']);
        $this->assertSame(1, $report['clicks']);
        $this->assertSame(1, $report['rows']->total());
        $this->assertSame(2, $report['rows'][0]->report_orders);
        $csv = app(TicaPromotionReport::class)->export(['plan' => 12, 'from' => '2026-11-12', 'to' => '2026-11-12']);
        ob_start();
        $csv->sendContent();
        $content = ob_get_clean();
        $this->assertStringContainsString('completed,NGN,1200.00,2,3600', $content);
    }

    private function schema(): void
    {
        Schema::create('organizers', function (Blueprint $t): void { $t->id(); $t->string('email'); $t->string('username'); $t->string('password'); $t->integer('status'); $t->decimal('amount', 12, 2); $t->timestamps(); });
        Schema::create('events', function (Blueprint $t): void { $t->id(); $t->unsignedBigInteger('organizer_id'); $t->integer('status'); $t->string('is_featured')->nullable(); $t->timestamps(); });
        Schema::create('tica_promotion_plans', function (Blueprint $t): void {
            $t->id(); $t->string('name'); $t->string('slug')->nullable(); $t->string('placement'); $t->string('type')->nullable(); $t->string('description')->nullable();
            $t->decimal('price', 12, 2); $t->string('currency', 3); $t->integer('duration_days'); $t->boolean('is_active'); $t->string('status');
            $t->json('settings')->nullable(); $t->json('benefits')->nullable(); $t->json('placements')->nullable(); $t->json('eligibility')->nullable();
            $t->boolean('approval_required'); $t->integer('priority'); $t->integer('capacity')->nullable(); $t->integer('max_concurrent')->nullable();
            $t->timestamp('available_from')->nullable(); $t->timestamp('available_until')->nullable(); $t->timestamp('archived_at')->nullable(); $t->unsignedBigInteger('duplicated_from_id')->nullable(); $t->timestamps();
        });
        Schema::create('tica_promotion_campaigns', function (Blueprint $t): void {
            $t->id(); $t->string('reference')->nullable(); $t->unsignedBigInteger('organizer_id'); $t->unsignedBigInteger('event_id'); $t->unsignedBigInteger('plan_id');
            $t->string('placement')->nullable(); $t->unsignedBigInteger('payment_transaction_id')->nullable(); $t->unsignedBigInteger('approved_by')->nullable();
            $t->string('status'); $t->string('payment_status'); $t->string('payment_reference')->nullable(); $t->string('headline')->nullable(); $t->text('body')->nullable();
            $t->string('destination_url')->nullable(); $t->string('creative_path')->nullable(); $t->integer('priority')->default(100);
            $t->integer('impressions')->default(0); $t->integer('clicks')->default(0); $t->integer('attributed_orders')->default(0); $t->integer('attributed_tickets')->default(0); $t->decimal('attributed_revenue', 14, 2)->default(0);
            $t->decimal('price', 12, 2); $t->string('currency', 3); $t->timestamp('paid_at')->nullable(); $t->timestamp('starts_at')->nullable(); $t->timestamp('ends_at')->nullable(); $t->timestamp('approved_at')->nullable(); $t->timestamp('paused_at')->nullable(); $t->timestamp('cancelled_at')->nullable(); $t->timestamp('refunded_at')->nullable(); $t->text('admin_notes')->nullable(); $t->text('change_request')->nullable(); $t->json('metadata')->nullable(); $t->timestamps();
        });
        Schema::create('tica_promotion_events', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('campaign_id'); $t->string('event_type');
            $t->string('currency', 3); $t->decimal('amount', 12, 2); $t->timestamp('occurred_at'); $t->timestamps();
        });
        Schema::create('basic_settings', function (Blueprint $t): void {
            $t->id(); $t->integer('uniqid'); $t->boolean('organizer_email_verification');
            $t->string('base_currency_text'); $t->string('base_currency_symbol');
        });
        DB::table('basic_settings')->insert(['uniqid' => 12345, 'organizer_email_verification' => false, 'base_currency_text' => 'NGN', 'base_currency_symbol' => '₦']);
        Schema::create('payment_intents', function (Blueprint $t): void {
            $t->id(); $t->string('gateway'); $t->string('reference'); $t->unsignedBigInteger('event_id'); $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('status'); $t->decimal('amount', 12, 2); $t->string('currency', 3); $t->text('email'); $t->text('payload');
            $t->text('authorization_url')->nullable(); $t->text('last_error')->nullable(); $t->timestamp('expires_at')->nullable(); $t->timestamps();
            $t->string('gateway_transaction_id')->nullable(); $t->timestamp('processed_at')->nullable();
        });
        Schema::create('transactions', function (Blueprint $t): void { $t->id(); $t->string('currency')->nullable(); $t->string('transcation_id'); $t->unsignedBigInteger('booking_id')->nullable(); $t->integer('transcation_type'); $t->unsignedBigInteger('customer_id')->nullable(); $t->unsignedBigInteger('organizer_id')->nullable(); $t->integer('payment_status'); $t->string('payment_method')->nullable(); $t->decimal('grand_total', 12, 2); $t->decimal('pre_balance', 12, 2)->nullable(); $t->decimal('after_balance', 12, 2)->nullable(); $t->string('gateway_type')->nullable(); $t->string('currency_symbol')->nullable(); $t->string('currency_symbol_position')->nullable(); $t->timestamps(); });
        Schema::table('transactions', function (Blueprint $t): void {
            $t->string('gateway')->nullable(); $t->string('gateway_reference')->nullable();
        });
        Schema::create('financial_ledger_accounts', function (Blueprint $t): void { $t->id(); $t->string('public_id')->unique(); $t->string('owner_type')->nullable(); $t->unsignedBigInteger('owner_id')->nullable(); $t->string('code'); $t->string('name'); $t->string('category'); $t->string('normal_balance'); $t->string('currency', 3); $t->boolean('is_active'); $t->timestamps(); $t->unique(['owner_type', 'owner_id', 'code', 'currency']); });
        Schema::create('financial_ledger_transactions', function (Blueprint $t): void { $t->id(); $t->string('public_id')->unique(); $t->string('reference')->unique(); $t->string('kind'); $t->string('source_type')->nullable(); $t->unsignedBigInteger('source_id')->nullable(); $t->timestamp('occurred_at'); $t->json('metadata')->nullable(); $t->timestamps(); });
        Schema::create('financial_ledger_entries', function (Blueprint $t): void { $t->id(); $t->unsignedBigInteger('financial_ledger_transaction_id'); $t->unsignedBigInteger('financial_ledger_account_id'); $t->string('direction'); $t->unsignedBigInteger('amount_minor'); $t->string('currency', 3); $t->timestamps(); });
        Schema::create('audit_logs', function (Blueprint $t): void { $t->id(); $t->string('actor_type'); $t->unsignedBigInteger('actor_id')->nullable(); $t->string('action'); $t->string('subject_type')->nullable(); $t->unsignedBigInteger('subject_id')->nullable(); $t->json('before')->nullable(); $t->json('after')->nullable(); $t->json('metadata')->nullable(); $t->string('request_id')->nullable(); $t->string('ip_address')->nullable(); $t->text('user_agent')->nullable(); $t->timestamp('created_at'); });
    }
}
