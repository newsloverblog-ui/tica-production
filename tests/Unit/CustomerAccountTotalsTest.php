<?php

namespace Tests\Unit;

use App\Models\Customer;
use App\Models\Language;
use App\Services\TicaUi\EventCatalog;
use App\Services\TicaUi\TicaUiPayload;
use Illuminate\Support\Facades\DB;
use PDO;
use ReflectionMethod;
use Tests\TestCase;

class CustomerAccountTotalsTest extends TestCase
{
    public function test_postgres_account_totals_quote_the_legacy_payment_status_column(): void
    {
        config([
            'database.default' => 'pgsql',
            'database.connections.pgsql' => ['driver' => 'pgsql', 'database' => 'unused'],
        ]);
        DB::purge('pgsql');
        $connection = DB::connection('pgsql');
        // Pretend mode still needs a PDO instance to quote bindings in its query log.
        $connection->setPdo(new PDO('sqlite::memory:'));

        $customer = new Customer();
        $customer->id = 1;
        $this->actingAs($customer, 'customer');

        $account = new ReflectionMethod(TicaUiPayload::class, 'account');
        $queries = $connection->pretend(fn () => $account->invoke(
            app(TicaUiPayload::class),
            new EventCatalog(new Language()),
            collect()
        ));

        $totals = collect($queries)->first(fn (array $query) => str_contains($query['query'], 'as spent'));
        $this->assertNotNull($totals);
        $this->assertStringContainsString('CASE WHEN "paymentStatus" =', $totals['query']);
        $this->assertSame(['free', 1, 'completed', 'free'], $totals['bindings']);
    }
}
