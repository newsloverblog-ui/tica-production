<?php

namespace Tests\Unit;

use App\Services\EventCancellationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * Organisers can undo a cancellation only when it reached nobody: no orders,
 * tickets, registrations, invitations or refunds.
 */
class EventUncancelTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        Schema::create('events', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organizer_id')->nullable(); $t->integer('status')->default(0);
            $t->string('lifecycle_status')->nullable(); $t->timestamp('sales_closed_at')->nullable();
            $t->timestamp('cancelled_at')->nullable(); $t->text('cancellation_reason')->nullable();
            $t->timestamp('archived_at')->nullable(); $t->timestamps();
        });
        Schema::create('bookings', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('event_id'); $t->string('paymentStatus'); $t->timestamps(); });
        Schema::create('booking_tickets', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('event_id'); $t->unsignedBigInteger('ticket_id')->nullable(); $t->timestamps(); });
        Schema::create('event_cancellation_requests', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('event_id'); $t->string('status'); $t->boolean('event_status_before_request')->default(true);
            $t->unsignedInteger('queued_refund_count')->default(0); $t->unsignedInteger('manual_review_count')->default(0); $t->timestamps();
        });
        Schema::create('event_cancellation_notifications', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('event_cancellation_request_id'); $t->unsignedBigInteger('booking_id')->nullable(); $t->string('status'); $t->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            foreach (['actor_type', 'action', 'subject_type', 'request_id', 'ip_address'] as $c) $t->string($c)->nullable();
            foreach (['actor_id', 'subject_id'] as $c) $t->unsignedBigInteger($c)->nullable();
            foreach (['before', 'after', 'metadata', 'user_agent'] as $c) $t->text($c)->nullable();
            $t->timestamp('created_at')->nullable();
        });

        DB::table('events')->insert(['id' => 1, 'organizer_id' => 7, 'status' => 0, 'lifecycle_status' => 'cancelled',
            'sales_closed_at' => now(), 'cancelled_at' => now(), 'cancellation_reason' => 'Venue issue']);
        DB::table('event_cancellation_requests')->insert(['id' => 1, 'event_id' => 1, 'status' => 'approved', 'event_status_before_request' => true]);
    }

    public function test_a_cancellation_that_reached_nobody_can_be_undone(): void
    {
        $event = app(EventCancellationService::class)->undoByOrganizer(1, 7);

        $this->assertSame(1, (int) $event->status);
        $this->assertSame('scheduled', $event->lifecycle_status);
        $this->assertNull($event->cancelled_at);
        $this->assertNull($event->sales_closed_at);
        $this->assertNull($event->cancellation_reason);
        $this->assertSame('withdrawn', DB::table('event_cancellation_requests')->where('id', 1)->value('status'));
    }

    public function test_it_cannot_be_undone_once_someone_had_a_ticket(): void
    {
        DB::table('bookings')->insert(['event_id' => 1, 'paymentStatus' => 'completed']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('can\'t be undone');
        app(EventCancellationService::class)->undoByOrganizer(1, 7);
    }

    public function test_it_cannot_be_undone_while_refunds_are_queued(): void
    {
        DB::table('event_cancellation_requests')->where('id', 1)->update(['queued_refund_count' => 2]);

        $this->expectException(RuntimeException::class);
        app(EventCancellationService::class)->undoByOrganizer(1, 7);
    }

    public function test_only_the_owner_can_undo(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('does not own');
        app(EventCancellationService::class)->undoByOrganizer(1, 8);
    }
}
