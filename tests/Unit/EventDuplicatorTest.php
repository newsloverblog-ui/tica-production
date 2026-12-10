<?php

namespace Tests\Unit;

use App\Models\Event;
use App\Services\EventDuplicator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class EventDuplicatorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');
        $this->schema();
        $this->seedEvent();
    }

    public function test_a_copy_is_a_new_draft_with_full_ticket_quantities_programme_and_free_seats(): void
    {
        $copy = app(EventDuplicator::class)->duplicate(Event::query()->findOrFail(1));

        $this->assertNotSame(1, (int) $copy->id);
        $this->assertSame(0, (int) $copy->status);
        $this->assertSame('scheduled', $copy->lifecycle_status);
        $this->assertSame('no', $copy->is_featured);
        $this->assertNull($copy->cancelled_at);
        $this->assertNull($copy->sales_closed_at);

        $content = DB::table('event_contents')->where('event_id', $copy->id)->first();
        $this->assertSame('Lagos Jazz Night (copy)', $content->title);
        $this->assertSame(1, DB::table('event_dates')->where('event_id', $copy->id)->count());

        $ticket = DB::table('tickets')->where('event_id', $copy->id)->first();
        // 7 left + 3 sold + 2 held = the original 12.
        $this->assertSame(12, (int) $ticket->ticket_available);
        $this->assertSame('Regular', DB::table('ticket_contents')->where('ticket_id', $ticket->id)->value('title'));

        $person = DB::table('event_programme_people')->where('event_id', $copy->id)->first();
        $this->assertSame((int) $person->id, (int) DB::table('event_agenda_items')->where('event_id', $copy->id)->value('programme_person_id'));

        $section = DB::table('seating_sections')->where('event_id', $copy->id)->first();
        $this->assertSame((int) $ticket->id, (int) $section->ticket_id);
        $seats = DB::table('event_seats')->where('event_id', $copy->id)->orderBy('label')->get();
        $this->assertSame(['available', 'unavailable'], $seats->pluck('status')->all());
        $this->assertNotSame('seat-1', $seats[0]->public_id);

        // The original is untouched.
        $this->assertSame(7, (int) DB::table('tickets')->where('id', 1)->value('ticket_available'));
        $this->assertSame(1, (int) Event::query()->findOrFail(1)->status);
    }

    public function test_a_live_event_goes_back_to_draft_only_while_nobody_has_a_ticket(): void
    {
        $duplicator = app(EventDuplicator::class);

        try {
            $duplicator->unpublish(Event::query()->findOrFail(1));
            $this->fail('An event with bookings must not be unpublished.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('already have tickets', $exception->errors()['event'][0]);
        }

        DB::table('bookings')->delete();
        $duplicator->unpublish(Event::query()->findOrFail(1));
        $this->assertSame(0, (int) Event::query()->findOrFail(1)->status);
    }

    private function seedEvent(): void
    {
        DB::table('events')->insert(['id' => 1, 'organizer_id' => 9, 'status' => 1, 'lifecycle_status' => 'scheduled', 'is_featured' => 'yes', 'date_type' => 'single', 'sales_closed_at' => null]);
        DB::table('event_contents')->insert(['event_id' => 1, 'language_id' => 1, 'title' => 'Lagos Jazz Night', 'slug' => 'lagos-jazz-night']);
        DB::table('event_dates')->insert(['event_id' => 1, 'start_date' => '2027-01-10']);
        DB::table('tickets')->insert(['id' => 1, 'event_id' => 1, 'title' => 'Regular', 'ticket_available_type' => 'limited', 'ticket_available' => 7, 'seating_mode' => 'reserved', 'admits' => 1]);
        DB::table('ticket_contents')->insert(['ticket_id' => 1, 'language_id' => 1, 'title' => 'Regular']);
        foreach ([1, 2, 3] as $n) {
            DB::table('booking_tickets')->insert(['event_id' => 1, 'ticket_id' => 1, 'revoked_at' => null]);
        }
        DB::table('ticket_reservations')->insert(['ticket_id' => 1, 'status' => 'active', 'quantity' => 2]);
        DB::table('bookings')->insert(['event_id' => 1, 'paymentStatus' => 'completed']);
        DB::table('event_programme_people')->insert(['id' => 1, 'event_id' => 1, 'name' => 'Ada']);
        DB::table('event_agenda_items')->insert(['event_id' => 1, 'programme_person_id' => 1, 'title' => 'Opening']);
        DB::table('seating_sections')->insert(['id' => 1, 'event_id' => 1, 'ticket_id' => 1, 'name' => 'Main floor']);
        DB::table('seating_rows')->insert(['id' => 1, 'event_id' => 1, 'section_id' => 1, 'label' => 'A']);
        DB::table('event_seats')->insert([
            ['public_id' => 'seat-1', 'event_id' => 1, 'section_id' => 1, 'row_id' => 1, 'ticket_id' => 1, 'label' => 'A1', 'status' => 'sold'],
            ['public_id' => 'seat-2', 'event_id' => 1, 'section_id' => 1, 'row_id' => 1, 'ticket_id' => 1, 'label' => 'A2', 'status' => 'unavailable'],
        ]);
    }

    private function schema(): void
    {
        Schema::create('events', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organizer_id')->nullable(); $t->integer('status')->default(0);
            $t->string('lifecycle_status')->nullable(); $t->string('is_featured')->nullable(); $t->string('date_type')->nullable();
            $t->timestamp('sales_closed_at')->nullable(); $t->timestamp('cancelled_at')->nullable(); $t->text('cancellation_reason')->nullable();
            $t->timestamp('archived_at')->nullable(); $t->timestamps();
        });
        Schema::create('event_contents', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('event_id'); $t->unsignedBigInteger('language_id'); $t->string('title'); $t->string('slug'); $t->timestamps();
        });
        Schema::create('event_dates', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('event_id'); $t->date('start_date')->nullable(); $t->timestamps(); });
        Schema::create('event_images', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('event_id'); $t->string('image')->nullable(); $t->timestamps(); });
        Schema::create('tickets', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('event_id'); $t->string('title')->nullable(); $t->string('ticket_available_type')->nullable();
            $t->integer('ticket_available')->nullable(); $t->string('seating_mode')->nullable(); $t->integer('admits')->default(1);
            $t->timestamps(); $t->softDeletes();
        });
        Schema::create('ticket_contents', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('ticket_id'); $t->unsignedBigInteger('language_id'); $t->string('title'); $t->timestamps(); });
        Schema::create('booking_tickets', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('event_id'); $t->unsignedBigInteger('ticket_id'); $t->timestamp('revoked_at')->nullable(); $t->timestamps(); });
        Schema::create('ticket_reservations', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('ticket_id'); $t->string('status'); $t->integer('quantity'); $t->timestamps(); });
        Schema::create('bookings', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('event_id'); $t->string('paymentStatus'); $t->timestamps(); });
        Schema::create('event_programme_people', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('event_id'); $t->string('name'); $t->timestamps(); });
        Schema::create('event_agenda_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('event_id'); $t->unsignedBigInteger('programme_person_id')->nullable(); $t->string('title'); $t->timestamps(); });
        Schema::create('seating_sections', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('event_id'); $t->unsignedBigInteger('ticket_id')->nullable(); $t->string('name'); $t->timestamps(); });
        Schema::create('seating_rows', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('event_id'); $t->unsignedBigInteger('section_id'); $t->string('label'); $t->timestamps(); });
        Schema::create('event_seats', function (Blueprint $t) {
            $t->id(); $t->string('public_id')->unique(); $t->unsignedBigInteger('event_id'); $t->unsignedBigInteger('section_id');
            $t->unsignedBigInteger('row_id'); $t->unsignedBigInteger('ticket_id')->nullable(); $t->string('label'); $t->string('status'); $t->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            foreach (['actor_type', 'action', 'subject_type', 'request_id', 'ip_address'] as $c) $t->string($c)->nullable();
            foreach (['actor_id', 'subject_id'] as $c) $t->unsignedBigInteger($c)->nullable();
            foreach (['before', 'after', 'metadata', 'user_agent'] as $c) $t->text($c)->nullable();
            $t->timestamp('created_at')->nullable();
        });
    }
}
