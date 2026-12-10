<?php

namespace Tests\Unit;

use App\Http\Controllers\BackEnd\BroadcastController;
use App\Models\SubscriberCampaign;
use App\Services\SubscriberCampaignService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminBroadcastTest extends TestCase
{
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->useIsolatedDatabase();

        foreach (['customers', 'organizers'] as $table) {
            Schema::dropIfExists($table);
            Schema::create($table, function ($t) {
                $t->id();
                $t->string('email')->nullable();
                $t->integer('status')->default(1);
                $t->timestamp('email_verified_at')->nullable();
                $t->timestamps();
            });
        }
        Schema::dropIfExists('organizer_notifications');
        Schema::create('organizer_notifications', function ($t) {
            $t->id();
            $t->unsignedBigInteger('organizer_id');
            $t->string('kind', 40);
            $t->string('title');
            $t->string('body', 500)->nullable();
            $t->string('url', 500)->nullable();
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });

        DB::table('customers')->insert([
            ['email' => 'ada@example.com', 'status' => 1, 'email_verified_at' => now()],
            ['email' => 'off@example.com', 'status' => 0, 'email_verified_at' => now()],
            ['email' => 'new@example.com', 'status' => 1, 'email_verified_at' => null],
        ]);
        DB::table('organizers')->insert([
            ['email' => 'host@example.com', 'status' => 1, 'email_verified_at' => now()],
            ['email' => 'gone@example.com', 'status' => 0, 'email_verified_at' => now()],
        ]);

        $sent = &$this->sent;
        $this->app->instance(SubscriberCampaignService::class, new class($sent) extends SubscriberCampaignService {
            public function __construct(private array &$sent) {}

            public function createForRecipients(string $subject, string $body, ?int $adminId, iterable $recipients): SubscriberCampaign
            {
                foreach ($recipients as $recipient) {
                    $this->sent[] = $recipient['email'];
                }
                $campaign = new SubscriberCampaign();
                $campaign->total_count = count($this->sent);
                $this->sent['__body'] = $body;

                return $campaign;
            }
        });
    }

    /** Run on a private in-memory database so CI's shared MySQL schema is never touched. */
    private function useIsolatedDatabase(): void
    {
        config(['database.connections.isolated_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]);
        DB::purge('isolated_test');
        DB::setDefaultConnection('isolated_test');
    }

    private function send(array $input): void
    {
        $request = Request::create('/admin/customer-management/message-everyone', 'POST', $input + [
            'subject' => 'Hello',
            'message' => "Line one\n<script>x</script>",
        ]);
        $this->app->instance('request', $request);
        app(BroadcastController::class)->store($request, app(SubscriberCampaignService::class));
    }

    public function test_everyone_reaches_only_active_customers_and_organizers(): void
    {
        $this->send(['audience' => 'everyone']);
        $body = $this->sent['__body'];
        unset($this->sent['__body']);

        $this->assertSame(['ada@example.com', 'new@example.com', 'host@example.com'], array_values($this->sent));
        $this->assertStringNotContainsString('<script>', $body);
        $this->assertStringContainsString('Line one<br', $body);
    }

    public function test_audience_and_verified_filters_apply(): void
    {
        $this->send(['audience' => 'customers', 'verified_only' => '1']);
        unset($this->sent['__body']);
        $this->assertSame(['ada@example.com'], array_values($this->sent));
        $this->assertSame(0, DB::table('organizer_notifications')->count());
    }

    public function test_organizers_can_also_get_a_dashboard_notice(): void
    {
        $this->send(['audience' => 'organizers', 'notify_dashboard' => '1']);
        unset($this->sent['__body']);

        $this->assertSame(['host@example.com'], array_values($this->sent));
        $this->assertSame(1, DB::table('organizer_notifications')->where('kind', 'announcement')->count());
    }
}
