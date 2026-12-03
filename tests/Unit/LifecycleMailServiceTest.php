<?php

namespace Tests\Unit;

use App\Jobs\SendApplicationMailDelivery;
use App\Models\ApplicationMailDelivery;
use App\Models\Event;
use App\Models\Event\Booking;
use App\Models\Event\EventContent;
use App\Models\Organizer;
use App\Services\LifecycleMailService;
use App\Services\OrganizerLifecycleNotifications;
use App\Support\LifecycleMailCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LifecycleMailServiceTest extends TestCase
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
        (require database_path('migrations/2026_11_03_150000_create_application_mail_deliveries_table.php'))->up();
        (require database_path('migrations/2026_11_05_160000_add_application_mail_dispatch_metadata.php'))->up();
        Queue::fake();
    }

    public function test_catalog_contains_every_requested_buyer_and_organizer_flow(): void
    {
        $this->assertCount(22, LifecycleMailCatalog::kinds());
        $this->assertSame(10, collect(LifecycleMailCatalog::kinds())->filter(fn ($kind) => str_starts_with($kind, 'buyer.'))->count());
        $this->assertSame(12, collect(LifecycleMailCatalog::kinds())->filter(fn ($kind) => str_starts_with($kind, 'organizer.'))->count());

        foreach (LifecycleMailCatalog::kinds() as $kind) {
            $message = LifecycleMailCatalog::compose($kind, [
                'first_name' => 'Ada', 'event_title' => 'Tica Live',
                'event_url' => 'https://tica.test/events/tica-live',
            ]);
            $this->assertSame($kind, $message['kind']);
            $this->assertNotSame('', trim($message['subject']));
            $this->assertNotSame('', trim($message['title']));
            $this->assertNotSame('', trim($message['preheader']));
        }
    }

    public function test_branded_renderer_contains_order_fee_tickets_actions_and_safe_copy(): void
    {
        $message = LifecycleMailCatalog::compose(LifecycleMailCatalog::BUYER_ORDER_CONFIRMATION, [
            'first_name' => 'Ada', 'event_title' => 'Tica Live', 'order_reference' => 'TIC-1042',
            'event_image' => 'https://tica.test/flyers/tica-live.jpg', 'event_date' => 'Sat, 28 Nov 2026',
            'event_time' => '3:59 PM', 'event_venue' => 'Owerri, Nigeria',
            'ticket_count' => 2, 'subtotal' => '₦20,000', 'booking_fee' => '₦1,200',
            'total' => '₦21,200', 'tickets_url' => 'https://tica.test/tickets',
            'calendar_url' => 'https://tica.test/calendar',
            'tickets' => [
                ['label' => 'General admission', 'holder' => 'Ada Okafor', 'reference' => 'TIC-1042-1', 'qr' => 'data:image/svg+xml;base64,PHN2Zy8+'],
                ['label' => 'General admission', 'holder' => 'Nneka Okafor', 'reference' => 'TIC-1042-2', 'qr' => 'data:image/svg+xml;base64,PHN2Zy8+'],
            ],
        ]);
        $html = view('emails.lifecycle', compact('message'))->render();

        $this->assertStringContainsString('tica', $html);
        $this->assertStringContainsString('Let the night begin.', $html);
        $this->assertStringContainsString('font-size:30px;font-weight:650', $html);
        $this->assertStringContainsString('font-size:22px;font-weight:650', $html);
        $this->assertStringContainsString('bgcolor="#2F5BD8"', $html);
        $this->assertStringContainsString('bgcolor="#EBF1FE"', $html);
        $this->assertStringNotContainsString('#EAF6EC', $html);
        $this->assertStringContainsString('Hi Ada, your booking for Tica Live is confirmed.', $html);
        $this->assertStringContainsString('https://tica.test/flyers/tica-live.jpg', $html);
        $this->assertStringContainsString('Owerri, Nigeria', $html);
        $this->assertStringContainsString('Order summary', $html);
        $this->assertStringContainsString('2 × General admission', $html);
        $this->assertStringContainsString('Booking fee', $html);
        $this->assertStringContainsString('₦1,200', $html);
        $this->assertSame(2, substr_count($html, 'Ticket QR code'));
        $this->assertStringContainsString('Open tickets', $html);
        $this->assertStringContainsString('Add to calendar', $html);
        $this->assertStringContainsString('before leaving home', $html);
        $this->assertLessThan(strpos($html, 'Open tickets'), strpos($html, 'email-event-overlay" height='));
        $this->assertStringContainsString('/policies/privacy', $html);
    }

    public function test_queue_once_is_encrypted_durable_and_idempotent_for_a_source(): void
    {
        $source = new Event();
        $source->forceFill(['id' => 42]);
        $source->exists = true;
        $service = app(LifecycleMailService::class);
        $data = ['event_title' => 'Tica Live', 'event_url' => 'https://tica.test/events/42'];

        $first = $service->queueOnce(
            LifecycleMailCatalog::ORGANIZER_EVENT_PUBLISHED,
            'Organizer@Example.com',
            $data,
            $source
        );
        $second = $service->queueOnce(
            LifecycleMailCatalog::ORGANIZER_EVENT_PUBLISHED,
            'organizer@example.com',
            $data,
            $source
        );

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, ApplicationMailDelivery::query()->count());
        $raw = DB::table('application_mail_deliveries')->first();
        $this->assertStringNotContainsString('organizer@example.com', (string) $raw->recipient_email);
        $this->assertStringNotContainsString('Tica Live', (string) $raw->body);
        Queue::assertPushed(SendApplicationMailDelivery::class, 1);
    }

    public function test_organizer_is_notified_for_draft_creation_and_once_when_published(): void
    {
        $organizer = new Organizer(['username' => 'Tica events', 'email' => 'organizer@example.com']);
        $event = new Event(['organizer_id' => 14, 'status' => 0]);
        $event->id = 42;
        $event->setRelation('organizer', $organizer);
        $event->setRelation('information', new EventContent(['title' => 'Tica Live', 'slug' => 'tica-live']));
        $notifications = app(OrganizerLifecycleNotifications::class);

        $notifications->eventAdded($event);
        $event->status = 1;
        $notifications->eventAdded($event);
        $notifications->eventAdded($event);

        $this->assertSame(
            ['Tica Live was saved as a draft', 'Tica Live is live'],
            ApplicationMailDelivery::query()->orderBy('id')->pluck('subject')->all()
        );
        Queue::assertPushed(SendApplicationMailDelivery::class, 2);
    }

    public function test_paid_order_always_notifies_organizer_once(): void
    {
        Schema::create('booking_tickets', function ($table) {
            $table->id();
            $table->unsignedBigInteger('booking_id');
        });
        $organizer = new Organizer(['username' => 'Tica events', 'email' => 'organizer@example.com']);
        $organizer->forceFill(['notification_preferences' => ['notify_sale' => false]]);
        $booking = new Booking(['organizer_id' => 14, 'price' => 2000, 'quantity' => 2, 'paymentStatus' => 'pending']);
        $booking->id = 72;
        $booking->setRelation('organizer', $organizer);
        $booking->setRelation('event', new EventContent(['title' => 'Tica Live']));
        $notifications = app(OrganizerLifecycleNotifications::class);

        $notifications->sale($booking);
        $this->assertDatabaseCount('application_mail_deliveries', 0);

        $booking->paymentStatus = 'completed';
        $notifications->sale($booking);
        $notifications->sale($booking);

        $delivery = ApplicationMailDelivery::query()->sole();
        $this->assertSame('organizer.new_sale', $delivery->kind);
        $this->assertSame('organizer@example.com', $delivery->recipient_email);
        $this->assertStringContainsString('New ticket sale for Tica Live', $delivery->subject);
        $this->assertStringContainsString('₦2,000.00', $delivery->body);
    }
}
