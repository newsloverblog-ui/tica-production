<?php

namespace Tests\Unit;

use App\Models\ApplicationMailDelivery;
use App\Models\PaymentIntent;
use App\Support\LifecycleMailCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DispatchLifecycleNotificationPreferencesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite', [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        Schema::create('organizers', function (Blueprint $table): void {
            $table->id();
            $table->string('email')->nullable();
            $table->boolean('status')->default(true);
            $table->json('preferences')->nullable();
            $table->timestamps();
        });
        Schema::create('bookings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organizer_id');
            $table->string('paymentStatus')->nullable();
            $table->unsignedInteger('quantity')->default(0);
            $table->decimal('price', 12, 2)->default(0);
            $table->decimal('tax', 12, 2)->default(0);
            $table->decimal('refunded_amount', 12, 2)->default(0);
            $table->timestamps();
        });
        (require database_path('migrations/2026_11_03_150000_create_application_mail_deliveries_table.php'))->up();
        (require database_path('migrations/2026_11_05_160000_add_application_mail_dispatch_metadata.php'))->up();
        (require database_path('migrations/2026_11_10_121000_add_dedupe_key_to_application_mail_deliveries.php'))->up();
        Queue::fake();
    }

    public function test_daily_and_weekly_digests_only_queue_for_opted_in_organizers(): void
    {
        DB::table('organizers')->insert([
            [
                'email' => 'summaries@example.test', 'status' => true,
                'preferences' => json_encode(['daily_summary' => true]),
                'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'email' => 'no-summaries@example.test', 'status' => true,
                'preferences' => json_encode(['daily_summary' => false]),
                'created_at' => now(), 'updated_at' => now(),
            ],
        ]);

        $this->artisan('notifications:dispatch-lifecycle', ['--mode' => 'daily'])
            ->expectsOutput('Queued 1 lifecycle notification(s).')
            ->assertSuccessful();
        $this->artisan('notifications:dispatch-lifecycle', ['--mode' => 'weekly'])
            ->expectsOutput('Queued 1 lifecycle notification(s).')
            ->assertSuccessful();

        $deliveries = ApplicationMailDelivery::query()
            ->where('kind', LifecycleMailCatalog::ORGANIZER_SALES_SUMMARY)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $deliveries);
        $this->assertSame(['summaries@example.test', 'summaries@example.test'], $deliveries->pluck('recipient_email')->all());
    }

    public function test_reminders_use_booked_sessions_and_online_links_wait_for_the_release_time(): void
    {
        $this->createEventNotificationSchema();
        $this->travelTo(\Carbon\Carbon::parse('2026-12-04 18:00:00', 'Africa/Lagos'));
        DB::table('events')->insert([
            'id' => 7, 'event_type' => 'online', 'date_type' => 'multiple', 'status' => 1,
            'timezone' => 'Africa/Lagos', 'online_join_url' => \Illuminate\Support\Facades\Crypt::encryptString('https://example.test/join'),
            'join_reveal_minutes' => 15,
        ]);
        DB::table('event_contents')->insert(['event_id' => 7, 'title' => 'Evening Class']);
        DB::table('event_dates')->insert([
            ['event_id' => 7, 'start_date_time' => '2026-12-02 18:00:00'],
            ['event_id' => 7, 'start_date_time' => '2026-12-05 18:00:00'],
        ]);
        foreach ([
            ['active@example.test', '2026-12-05 18:00:00', null],
            ['earlier@example.test', '2026-12-02 18:00:00', null],
            ['refunded@example.test', '2026-12-05 18:00:00', 'refunded'],
        ] as [$email, $session, $refundStatus]) {
            DB::table('bookings')->insert([
                'organizer_id' => 1, 'event_id' => 7, 'paymentStatus' => 'completed',
                'email' => $email, 'event_date' => $session, 'refund_status' => $refundStatus,
            ]);
        }

        $this->artisan('notifications:dispatch-lifecycle', ['--mode' => 'hourly'])->assertSuccessful();
        $reminder = ApplicationMailDelivery::query()->sole();
        $this->assertSame('active@example.test', $reminder->recipient_email);
        $this->assertStringContainsString('5 Dec 2026', $reminder->body);
        $this->assertStringContainsString('/event-booking-complete?', $reminder->body);

        $this->travelTo(\Carbon\Carbon::parse('2026-12-05 17:44:00', 'Africa/Lagos'));
        $this->artisan('notifications:dispatch-lifecycle', ['--mode' => 'join'])->assertSuccessful();
        $this->assertDatabaseCount('application_mail_deliveries', 1);

        $this->travelTo(\Carbon\Carbon::parse('2026-12-05 17:45:00', 'Africa/Lagos'));
        $this->artisan('notifications:dispatch-lifecycle', ['--mode' => 'join'])->assertSuccessful();
        $this->artisan('notifications:dispatch-lifecycle', ['--mode' => 'join'])->assertSuccessful();
        $join = ApplicationMailDelivery::query()->where('kind', LifecycleMailCatalog::BUYER_ONLINE_JOIN)->sole();
        $this->assertSame('active@example.test', $join->recipient_email);
        $this->assertStringContainsString('https://example.test/join', $join->body);
    }

    public function test_recovery_links_use_the_payment_intents_provider(): void
    {
        foreach (['paystack', 'monnify', 'stripe', 'flutterwave'] as $gateway) {
            $intent = new PaymentIntent(['gateway' => $gateway, 'reference' => 'event-reference']);
            $url = $intent->recoveryUrl();
            $this->assertStringContainsString('/'.$gateway.'/recovery/event-reference', $url);
            $this->assertTrue(\Illuminate\Http\Request::create($url)->hasValidSignature());
        }
    }

    public function test_pending_and_failed_payments_email_the_same_gateway_link(): void
    {
        $this->createEventNotificationSchema();
        $intent = PaymentIntent::create([
            'gateway' => 'flutterwave', 'reference' => 'checkout-1', 'status' => 'pending',
            'email' => 'buyer@example.test', 'amount' => 1000, 'currency' => 'NGN',
        ]);
        $intent->forceFill(['created_at' => now()->subHours(2)])->save();

        $this->artisan('notifications:dispatch-lifecycle', ['--mode' => 'hourly'])->assertSuccessful();
        $intent->update(['status' => 'failed']);
        $this->artisan('notifications:dispatch-lifecycle', ['--mode' => 'hourly'])->assertSuccessful();

        $messages = ApplicationMailDelivery::query()->orderBy('id')->get();
        $this->assertSame(['template.payment_pending_reminder', 'template.payment_failed'], $messages->pluck('kind')->all());
        foreach ($messages as $message) {
            $this->assertStringContainsString('/flutterwave/recovery/checkout-1', $message->body);
        }
    }

    public function test_checkout_holds_do_not_send_a_false_sold_out_alert(): void
    {
        $this->createEventNotificationSchema();
        DB::table('organizers')->insert(['id' => 4, 'email' => 'organizer@example.test']);
        DB::table('events')->insert(['id' => 3, 'status' => 1, 'organizer_id' => 4, 'event_type' => 'venue']);
        DB::table('event_contents')->insert(['event_id' => 3, 'title' => 'Small show']);
        DB::table('tickets')->insert(['event_id' => 3, 'pricing_type' => 'normal', 'ticket_available_type' => 'limited', 'ticket_available' => 0]);
        DB::table('ticket_reservations')->insert(['event_id' => 3, 'status' => 'active', 'quantity' => 8]);
        $this->artisan('notifications:dispatch-lifecycle', ['--mode' => 'hourly'])->assertSuccessful();
        $this->assertDatabaseCount('application_mail_deliveries', 0);

        DB::table('ticket_reservations')->update(['status' => 'consumed']);
        $this->artisan('notifications:dispatch-lifecycle', ['--mode' => 'hourly'])->assertSuccessful();
        $delivery = ApplicationMailDelivery::query()->sole();
        $this->assertSame(LifecycleMailCatalog::ORGANIZER_INVENTORY_ALERT, $delivery->kind);
        $this->assertStringContainsString('sold out', $delivery->subject);
        $this->assertStringContainsString('/dashboard/tickets', $delivery->body);
    }

    private function createEventNotificationSchema(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->unsignedBigInteger('event_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            foreach (['email', 'event_date', 'refund_status'] as $field) {
                $table->string($field)->nullable();
            }
        });
        Schema::create('events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organizer_id')->nullable();
            $table->boolean('status')->default(true);
            foreach (['event_type', 'date_type', 'lifecycle_status', 'timezone', 'online_join_url', 'start_date', 'end_date_time'] as $field) {
                $table->string($field)->nullable();
            }
            $table->boolean('is_hybrid')->default(false);
            $table->unsignedInteger('join_reveal_minutes')->nullable();
        });
        Schema::create('event_contents', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('event_id'); $table->string('title');
        });
        Schema::create('event_dates', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('event_id'); $table->dateTime('start_date_time');
        });
        Schema::create('tickets', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('event_id'); $table->string('pricing_type');
            $table->string('ticket_available_type'); $table->unsignedInteger('ticket_available'); $table->softDeletes();
        });
        Schema::create('ticket_reservations', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('event_id'); $table->string('status'); $table->unsignedInteger('quantity');
        });
        Schema::create('payment_intents', function (Blueprint $table): void {
            $table->id(); $table->string('status'); $table->timestamp('expires_at')->nullable(); $table->timestamps();
            $table->unsignedBigInteger('event_id')->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            foreach (['gateway', 'reference', 'email', 'currency'] as $field) {
                $table->string($field)->nullable();
            }
        });
    }
}
