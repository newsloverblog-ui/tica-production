<?php

namespace App\Services;

use App\Models\TicaPromotionCampaign;
use App\Models\TicaPromotionEvent;
use App\Support\TicaCurrency;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicaPromotionReport
{
    public function summarize(array $filters): array
    {
        [$from, $through] = $this->period($filters);
        $currency = TicaCurrency::base();
        $purchases = $this->purchases($filters, $currency, $from, $through);
        $totals = (clone $purchases)->selectRaw('COUNT(*) as purchases, COALESCE(SUM(price), 0) as revenue')->first();
        $activity = TicaPromotionEvent::query()
            ->whereBetween('occurred_at', [$from, $through])
            ->whereHas('campaign', fn (Builder $query) => $this->campaignFilters($query, $filters, $currency))
            ->groupBy('event_type')
            ->selectRaw('event_type, COUNT(*) as total, SUM(CASE WHEN currency = ? THEN amount ELSE 0 END) as sales', [$currency])
            ->get()->keyBy('event_type');

        $clicks = (int) ($activity->get('click')->total ?? 0);
        $impressions = (int) ($activity->get('impression')->total ?? 0);
        $orders = (int) ($activity->get('conversion')->total ?? 0);
        $sales = (float) ($activity->get('conversion')->sales ?? 0);
        $revenue = (float) $totals->revenue;
        $bars = [];
        $days = (int) ceil(($from->diffInDays($through->startOfDay()) + 1) / 4);
        for ($start = $from; $start <= $through; $start = $end->addDay()->startOfDay()) {
            $end = min($through, $start->addDays($days - 1)->endOfDay());
            $bars[] = [
                'label' => $start->isSameDay($end) ? $start->format('j M') : $start->format('j M').' – '.$end->format('j M'),
                'revenue' => (float) (clone $purchases)->whereBetween('paid_at', [$start, $end])->sum('price'),
            ];
        }

        return [
            'from' => $from->toDateString(),
            'to' => $through->toDateString(),
            'plan' => $filters['plan'] ?? null,
            'currency' => $currency,
            'revenue' => $revenue,
            'purchases' => (int) $totals->purchases,
            'active' => $this->campaignFilters(TicaPromotionCampaign::query(), $filters, $currency)
                ->where('status', 'active')->where('starts_at', '<=', now())->where('ends_at', '>', now())->count(),
            'orders' => $orders,
            'sales' => $sales,
            'roas' => $revenue > 0 ? $sales / $revenue : null,
            'impressions' => $impressions,
            'clicks' => $clicks,
            'ctr' => $impressions > 0 ? $clicks / $impressions * 100 : null,
            'conversion' => $clicks > 0 ? $orders / $clicks * 100 : null,
            'bars' => $bars,
            'rows' => $this->rows($purchases, $from, $through, $currency)
                ->orderByDesc('paid_at')->orderByDesc('id')->paginate(10)->withQueryString(),
        ];
    }

    public function export(array $filters): StreamedResponse
    {
        [$from, $through] = $this->period($filters);
        $currency = TicaCurrency::base();
        $query = $this->rows($this->purchases($filters, $currency, $from, $through), $from, $through, $currency);

        return response()->streamDownload(function () use ($query, $currency): void {
            $stream = fopen('php://output', 'w');
            fputcsv($stream, ['Reference', 'Organizer', 'Event', 'Package', 'Start', 'End', 'Status', 'Currency', 'Paid', 'Ticket orders', 'Attributed sales'], ',', '"', '');
            foreach ($query->lazyById() as $campaign) {
                $values = [
                    $campaign->reference, $campaign->organizer?->username, $campaign->event?->information?->title,
                    $campaign->plan?->name, $campaign->starts_at?->toDateString(), $campaign->ends_at?->toDateString(),
                    $campaign->status, $currency, $campaign->price, $campaign->report_orders, $campaign->report_sales ?? 0,
                ];
                fputcsv($stream, array_map(fn ($value) => preg_match('/^[\s]*[=+\-@]/u', (string) $value) ? "'".$value : $value, $values), ',', '"', '');
            }
            fclose($stream);
        }, 'tica-promotion-report.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function period(array $filters): array
    {
        $through = CarbonImmutable::parse($filters['to'] ?? 'today')->endOfDay();
        $from = isset($filters['from'])
            ? CarbonImmutable::parse($filters['from'])->startOfDay()
            : $through->subDays(27)->startOfDay();
        if ($from > $through || $from->diffInDays($through) >= 366) {
            throw ValidationException::withMessages(['from' => 'Choose a valid date range of up to one year.']);
        }

        return [$from, $through];
    }

    private function campaignFilters(Builder $query, array $filters, string $currency): Builder
    {
        return $query->where('currency', $currency)
            ->when($filters['plan'] ?? null, fn (Builder $query, $id) => $query->where('plan_id', $id));
    }

    private function purchases(array $filters, string $currency, CarbonImmutable $from, CarbonImmutable $through): Builder
    {
        return $this->campaignFilters(TicaPromotionCampaign::query(), $filters, $currency)
            ->where('payment_status', 'paid')->where('price', '>', 0)->whereBetween('paid_at', [$from, $through]);
    }

    private function rows(Builder $query, CarbonImmutable $from, CarbonImmutable $through, string $currency): Builder
    {
        $conversions = fn (Builder $query) => $query->where('event_type', 'conversion')->whereBetween('occurred_at', [$from, $through]);

        return $query->with(['organizer:id,username', 'event.information', 'plan:id,name'])
            ->withCount(['analyticsEvents as report_orders' => $conversions])
            ->withSum(['analyticsEvents as report_sales' => fn (Builder $query) => $conversions($query)->where('currency', $currency)], 'amount');
    }
}
