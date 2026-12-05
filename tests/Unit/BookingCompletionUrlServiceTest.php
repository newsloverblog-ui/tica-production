<?php

namespace Tests\Unit;

use App\Http\Controllers\FrontEnd\TicaApiController;
use App\Models\Event\Booking;
use App\Services\BookingCompletionUrlService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BookingCompletionUrlServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        Schema::create('bookings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('event_id');
            $table->string('booking_id')->nullable();
            $table->string('email')->nullable();
            $table->string('paymentStatus')->nullable();
            $table->timestamps();
        });
    }

    public function test_completion_url_is_temporary_signed_and_tamper_evident(): void
    {
        $url = app(BookingCompletionUrlService::class)->make(42, 91, 'offline');

        $this->assertStringStartsWith('http', $url);
        $this->assertTrue(Request::create($url)->hasValidRelativeSignature());
        $this->assertStringContainsString('via=offline', $url);
        $this->assertFalse(Request::create(str_replace('id=42', 'id=43', $url))->hasValidRelativeSignature());
        $this->assertFalse(Request::create(str_replace('booking_id=91', 'booking_id=92', $url))->hasValidRelativeSignature());
    }

    public function test_completion_route_requires_a_valid_signature(): void
    {
        $route = Route::getRoutes()->getByName('event_booking.complete');

        $this->assertNotNull($route);
        $this->assertContains('signed:relative', $route->gatherMiddleware());
    }

    public function test_lookup_accepts_the_displayed_order_number_and_requires_the_checkout_email(): void
    {
        $booking = Booking::query()->create([
            'event_id' => 42,
            'email' => 'buyer@example.com',
            'paymentStatus' => 'completed',
        ]);
        $controller = app(TicaApiController::class);
        $reference = '#'.$booking->order_reference;
        $match = $controller->orderLookup(Request::create('/tica-api/order-lookup', 'POST', [
            'email' => 'Buyer@EXAMPLE.com',
            'ref' => $reference,
        ]));
        $mismatch = $controller->orderLookup(Request::create('/tica-api/order-lookup', 'POST', [
            'email' => 'buyer@example.net',
            'ref' => $reference,
        ]));

        $this->assertSame(200, $match->getStatusCode());
        $this->assertTrue(Request::create($match->getData()->redirect)->hasValidRelativeSignature());
        $this->assertSame(404, $mismatch->getStatusCode());
        $this->assertObjectNotHasProperty('redirect', $mismatch->getData());
    }

    public function test_ticket_download_signature_binds_the_booking_and_ticket_sequence(): void
    {
        $booking = Booking::query()->create(['event_id' => 42, 'booking_id' => 'public-reference']);
        $url = app(BookingCompletionUrlService::class)->tickets($booking, 3);

        $this->assertStringStartsWith('/event-booking-tickets.pdf?', $url);
        $this->assertContains('signed:relative', Route::getRoutes()->getByName('event_booking.tickets')->gatherMiddleware());
        $this->assertTrue(Request::create($url)->hasValidRelativeSignature());
        $this->assertFalse(Request::create(str_replace('sequence=3', 'sequence=4', $url))->hasValidRelativeSignature());
        $this->assertFalse(Request::create(str_replace('booking_id='.$booking->id, 'booking_id=99', $url))->hasValidRelativeSignature());
    }

    public function test_completion_signature_survives_a_proxy_host_change(): void
    {
        $url = app(BookingCompletionUrlService::class)->make(42, 91);
        $parts = parse_url($url);
        $proxyUrl = 'https://tica-production.vercel.app'.($parts['path'] ?? '/').'?'.($parts['query'] ?? '');

        $this->assertTrue(Request::create($proxyUrl)->hasValidRelativeSignature());
    }

    public function test_completion_booking_is_bound_to_the_signed_event(): void
    {
        $booking = Booking::query()->create([
            'event_id' => 42,
            'booking_id' => 'public-reference',
        ]);

        $resolved = app(BookingCompletionUrlService::class)->booking(42, $booking->id);
        $this->assertTrue($booking->is($resolved));

        $this->expectException(ModelNotFoundException::class);
        app(BookingCompletionUrlService::class)->booking(43, $booking->id);
    }

    public function test_controllers_do_not_generate_unsigned_completion_links(): void
    {
        $violations = [];

        foreach (File::allFiles(app_path('Http/Controllers')) as $file) {
            $contents = $file->getContents();
            if (str_contains($contents, "route('event_booking.complete")) {
                $violations[] = $file->getRelativePathname();
            }
        }

        $this->assertSame([], $violations, 'Unsigned booking completion redirects remain: '.implode(', ', $violations));
    }
}
