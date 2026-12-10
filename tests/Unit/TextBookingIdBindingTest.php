<?php

namespace Tests\Unit;

use App\Models\Withdraw;
use App\Services\WithdrawalTransactionEvidenceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * transactions.booking_id is a text column in the live Postgres database.
 * Postgres rejects text = integer, so every lookup must bind the id as text.
 */
class TextBookingIdBindingTest extends TestCase
{
    public function test_withdrawal_evidence_binds_the_withdrawal_id_as_text(): void
    {
        $this->useIsolatedDatabase();
        Schema::dropIfExists('transactions');
        Schema::create('transactions', function ($table) {
            $table->id();
            $table->string('booking_id')->nullable();
            $table->integer('transcation_type')->nullable();
        });

        $withdrawal = new Withdraw();
        $withdrawal->id = 7;

        DB::enableQueryLog();
        try {
            app(WithdrawalTransactionEvidenceService::class)->lockAndValidate($withdrawal);
            $this->fail('A withdrawal without a ledger row must not validate.');
        } catch (RuntimeException) {
            // expected: no reservation row exists
        }

        $query = collect(DB::getQueryLog())->first(fn ($q) => str_contains($q['query'], 'from "transactions"'));
        $this->assertNotNull($query);
        $this->assertSame('7', $query['bindings'][0]);
    }

    public function test_every_transactions_booking_id_filter_casts_its_value_to_text(): void
    {
        $files = [
            'app/Services/WithdrawalTransactionEvidenceService.php',
            'app/Services/PaymentRefundService.php',
            'app/Services/OfflineLedgerBackfillService.php',
            'app/Services/GatewayLedgerBackfillService.php',
        ];
        foreach ($files as $file) {
            $source = file_get_contents(base_path($file));
            $this->assertGreaterThan(0, substr_count($source, "->where('booking_id', "), "$file has no booking_id filter");
            $this->assertSame(
                substr_count($source, "->where('booking_id', "),
                substr_count($source, "->where('booking_id', (string) "),
                "$file binds booking_id without a text cast"
            );
        }

        $export = file_get_contents(base_path('app/Services/BookingExportQueryService.php'));
        $this->assertStringNotContainsString("whereColumn('transactions.booking_id', 'bookings.id')", $export);
    }

    /** Run on a private in-memory database so CI's shared MySQL schema is never touched. */
    private function useIsolatedDatabase(): void
    {
        config(['database.connections.isolated_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]);
        DB::purge('isolated_test');
        DB::setDefaultConnection('isolated_test');
    }
}
