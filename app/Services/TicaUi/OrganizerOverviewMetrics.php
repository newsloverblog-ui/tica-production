<?php

namespace App\Services\TicaUi;

use App\Models\Event\Booking;
use App\Models\Event\BookingTicket;
use App\Support\TicaCurrency;
use App\Support\EventFinancialBreakdown;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Period-scoped metrics for the organiser overview.
 *
 * The dashboard uses inclusive calendar-day windows: "Last 14 days" means
 * today plus the preceding 13 days. Free admissions count as tickets sold,
 * but only completed paid bookings contribute to gross sales.
 */
class OrganizerOverviewMetrics
{
    public function build(int $organizerId, array $eventIds, float $available): array
    {
        $today = today()->toImmutable();
        $windows = [
            'd14' => [$today->subDays(13), null],
            'd30' => [$today->subDays(29), null],
            'previous14' => [$today->subDays(27), $today->subDays(13)],
            'previous30' => [$today->subDays(59), $today->subDays(29)],
        ];

        $bookings = Booking::query()->where('organizer_id', $organizerId);
        $paid = (clone $bookings)->where('paymentStatus', 'completed');
        $this->baseCurrencyOnly($paid);
        $gross = $this->periodTotals($paid, 'created_at', EventFinancialBreakdown::bookingOrganizerRevenueSql(), $windows);
        $orders = $this->periodTotals($bookings->whereIn('paymentStatus', ['completed', 'free']), 'created_at', '1', $windows);

        $tickets = $views = [];
        if ($eventIds !== []) {
            $issued = BookingTicket::query()->whereIn('event_id', $eventIds)->whereNull('revoked_at');
            $tickets = $this->periodTotals($issued, 'created_at', '1', $windows);
            if (Schema::hasTable('funnel_analytics_events')) {
                $events = DB::table('funnel_analytics_events')->where('event_name', 'view_event')->whereIn('event_id', $eventIds);
                $views = $this->periodTotals($events, 'occurred_at', '1', $windows);
            }
        }

        $totals = static fn (string $key) => [
            'gross' => round((float) ($gross[$key] ?? 0), 2),
            'sold' => (int) ($tickets[$key] ?? 0),
            'views' => (int) ($views[$key] ?? 0),
            'orders' => (int) ($orders[$key] ?? 0),
        ];

        return [
            '14' => $totals('d14') + ['available' => round($available, 2), 'prev' => $totals('previous14')],
            '30' => $totals('d30') + ['available' => round($available, 2), 'prev' => $totals('previous30')],
            'all' => $totals('all_total') + ['available' => round($available, 2), 'prev' => null],
        ];
    }

    private function periodTotals(Builder|QueryBuilder $query, string $date, string $amount, array $windows): array
    {
        $query->selectRaw("SUM({$amount}) as all_total");
        foreach ($windows as $key => [$from, $until]) {
            $query->selectRaw(
                $until === null
                    ? "SUM(CASE WHEN {$date} >= ? THEN {$amount} ELSE 0 END) as {$key}"
                    : "SUM(CASE WHEN {$date} >= ? AND {$date} < ? THEN {$amount} ELSE 0 END) as {$key}",
                $until === null ? [$from] : [$from, $until]
            );
        }

        return (array) ($query instanceof Builder ? $query->toBase() : $query)->first();
    }

    private function baseCurrencyOnly(Builder $query): void
    {
        $base = TicaCurrency::base();

        $query->where(fn (Builder $builder) => $builder
            ->whereNull('currencyText')
            ->orWhere('currencyText', '')
            ->orWhere('currencyText', $base));
    }
}
