<?php

namespace App\Services\TicaUi;

use App\Models\Admin;
use App\Models\Customer;
use App\Models\Event;
use App\Models\Event\Booking;
use App\Models\Event\EventCategory;
use App\Models\Journal\Blog;
use App\Models\OperationalIncident;
use App\Models\Organizer;
use App\Models\PaymentIntent;
use App\Models\Transaction;
use App\Models\Withdraw;
use App\Services\PlatformEarningService;
use App\Support\EventFinancialBreakdown;
use App\Support\TicaCurrency;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The admin dashboard's reporting periods and activity lists.
 */
class AdminOverview
{
  private const PAID = ['completed'];
  private const COUNTED = ['completed', 'free', '1'];

  public function __construct(private int $languageId)
  {
  }

  public function build(): array
  {
    $base = TicaCurrency::base();

    return [
      'base' => ['code' => $base, 'symbol' => TicaCurrency::symbol($base), 'position' => (string) (DB::table('basic_settings')->value('base_currency_symbol_position') ?: 'left')],
      'lifetime' => $this->lifetime(),
      'counts' => $this->platformCounts(),
      'month' => $this->month(),
      'attention' => $this->attention(),
      'series' => $this->series(),
      'currencies' => $this->currencies(),
      'recent' => $this->recent(),
      'upcoming' => $this->upcoming(),
      'payouts' => $this->payouts(),
    ];
  }

  private function month(): array
  {
    $now = now();
    $start = $now->copy()->startOfMonth();
    $priorThrough = $now->copy()->subMonthNoOverflow();
    $priorStart = $priorThrough->copy()->startOfMonth();
    $tickets = Booking::query()->whereIn('paymentStatus', self::COUNTED)
      ->whereBetween('created_at', [$priorStart, $now])
      ->selectRaw('SUM(CASE WHEN created_at BETWEEN ? AND ? THEN quantity ELSE 0 END) as current_total', [$start, $now])
      ->selectRaw('SUM(CASE WHEN created_at BETWEEN ? AND ? THEN quantity ELSE 0 END) as prior_total', [$priorStart, $priorThrough])
      ->first();
    $paidOn = 'COALESCE(paid_at, reviewed_at, updated_at)';
    $payouts = Withdraw::query()->where('status', Withdraw::STATUS_PAID)
      ->whereBetween(DB::raw($paidOn), [$priorStart, $now])
      ->selectRaw("SUM(CASE WHEN {$paidOn} BETWEEN ? AND ? THEN amount ELSE 0 END) as current_total", [$start, $now])
      ->selectRaw("SUM(CASE WHEN {$paidOn} BETWEEN ? AND ? THEN amount ELSE 0 END) as prior_total", [$priorStart, $priorThrough])
      ->first();

    return [
      'through' => $now,
      'tickets' => (int) $tickets->current_total,
      'prior_tickets' => (int) $tickets->prior_total,
      'payouts' => round((float) $payouts->current_total, 2),
      'prior_payouts' => round((float) $payouts->prior_total, 2),
    ];
  }

  private function lifetime(): array
  {
    $earnings = app(PlatformEarningService::class)->snapshot();

    return [
      'revenue' => $earnings?->total_revenue,
      'earnings' => $earnings?->total_earning,
      'tickets' => (int) Booking::query()->whereIn('paymentStatus', self::COUNTED)->sum('quantity'),
      'payouts' => round((float) Withdraw::query()->where('status', Withdraw::STATUS_PAID)->sum('amount'), 2),
    ];
  }

  private function platformCounts(): array
  {
    $counts = [
      'events' => Event::query(),
      'categories' => EventCategory::query()->where('language_id', $this->languageId),
      'bookings' => Booking::query(),
      'transactions' => Transaction::query(),
      'blogs' => Blog::query(),
      'organisers' => Organizer::query(),
      'customers' => Customer::query(),
      'admins' => Admin::query(),
    ];
    $summary = DB::query();
    foreach ($counts as $name => $query) {
      $summary->selectSub($query->selectRaw('COUNT(*)')->toBase(), $name);
    }

    return array_map('intval', (array) $summary->first());
  }

  private function attention(): array
  {
    return [
      'transfers' => Booking::query()->where('paymentStatus', 'pending')->where('gatewayType', 'offline')->count(),
      'failed' => PaymentIntent::query()->where('status', 'failed')
        ->where('created_at', '>=', today())->where('created_at', '<', today()->addDay())->count(),
      'incidents' => OperationalIncident::query()->where('status', 'open')->count(),
    ];
  }

  /** The last 12 months, oldest first. */
  private function series(): array
  {
    $now = now();
    $start = $now->copy()->startOfMonth()->subMonths(11);
    $monthExpression = match (DB::getDriverName()) {
      'pgsql' => "TO_CHAR(created_at, 'YYYY-MM')",
      'sqlite' => "strftime('%Y-%m', created_at)",
      default => "DATE_FORMAT(created_at, '%Y-%m')",
    };
    $tickets = Booking::query()->whereIn('paymentStatus', self::COUNTED)->whereBetween('created_at', [$start, $now])
      ->selectRaw("{$monthExpression} as ym, SUM(quantity) as tickets, COUNT(*) as orders")
      ->groupByRaw($monthExpression)->get()->keyBy('ym');
    $out = [];
    for ($i = 0; $i < 12; $i++) {
      $month = $start->copy()->addMonths($i);
      $key = $month->format('Y-m');
      $out[] = [
        'label' => $month->format('M'),
        'title' => $month->format('F Y'),
        'tickets' => (int) ($tickets[$key]->tickets ?? 0),
        'orders' => (int) ($tickets[$key]->orders ?? 0),
      ];
    }

    return $out;
  }

  private function titles(array $eventIds): array
  {
    return DB::table('event_contents')->whereIn('event_id', $eventIds)->where('language_id', $this->languageId)->pluck('title', 'event_id')->all();
  }

  private function currencies(): array
  {
    $currencyColumn = DB::connection()->getQueryGrammar()->wrap('currencyText');
    $customerPaid = EventFinancialBreakdown::bookingCustomerPaidSql();
    $platformRevenue = EventFinancialBreakdown::bookingPlatformRevenueSql();

    return Booking::query()->whereIn('paymentStatus', self::PAID)->whereYear('created_at', now()->year)
      ->selectRaw("COALESCE(NULLIF(UPPER(TRIM({$currencyColumn})), ''), ?) as code, SUM({$customerPaid}) as sales, SUM({$platformRevenue}) as fees, COUNT(*) as orders", [TicaCurrency::base()])
      ->groupBy('code')->orderByDesc('sales')->get()
      ->map(fn ($row) => [
        'code' => (string) $row->code,
        'sales' => round((float) $row->sales, 2),
        'fees' => round((float) $row->fees, 2),
        'orders' => (int) $row->orders,
      ])->all();
  }

  private function recent(): array
  {
    $rows = Booking::query()->latest('id')->limit(7)
      ->get(['id', 'event_id', 'fname', 'lname', 'email', 'price', 'tax', 'quantity', 'paymentStatus', 'currencyText', 'created_at']);
    $titles = $this->titles($rows->pluck('event_id')->all());

    return $rows->map(fn (Booking $row) => [
      'id' => (int) $row->id,
      'reference' => $row->order_reference,
      'buyer' => trim($row->fname . ' ' . $row->lname) ?: (string) $row->email,
      'event' => $titles[$row->event_id] ?? __('Event #:id', ['id' => $row->event_id]),
      'tickets' => (int) $row->quantity,
      'amount' => round((float) $row->price + (float) $row->tax, 2),
      'currency' => strtoupper(trim((string) $row->currencyText)) ?: TicaCurrency::base(),
      'status' => (string) $row->paymentStatus,
      'when' => $row->created_at?->diffForHumans(),
    ])->all();
  }

  private function organisers(array $organizerIds): array
  {
    return DB::table('organizer_infos')->whereIn('organizer_id', $organizerIds)->pluck('name', 'organizer_id')->all()
      + Organizer::query()->whereIn('id', $organizerIds)->pluck('username', 'id')->all();
  }

  private function upcoming(): array
  {
    $today = today();
    $events = Event::query()->where('status', 1)->whereNull('cancelled_at')
      ->whereBetween('start_date', [$today->toDateString(), $today->copy()->addDays(60)->toDateString()])
      ->orderBy('start_date')->orderBy('start_time')->limit(5)->get(['id', 'start_date', 'start_time']);
    $titles = $this->titles($events->pluck('id')->all());
    $sold = Booking::query()->whereIn('event_id', $events->pluck('id'))->whereIn('paymentStatus', self::COUNTED)->groupBy('event_id')->selectRaw('event_id, SUM(quantity) as n')->pluck('n', 'event_id');

    return $events->map(function ($event) use ($titles, $sold, $today) {
      $start = Carbon::parse($event->start_date . ' ' . ($event->start_time ?: '00:00'));
      $days = $today->diffInDays($start->copy()->startOfDay(), false);

      return [
        'id' => (int) $event->id,
        'title' => $titles[$event->id] ?? __('Event #:id', ['id' => $event->id]),
        'date' => $start->format('D j M, g:i A'),
        'iso' => $start->toIso8601String(),
        'sold' => (int) ($sold[$event->id] ?? 0),
        'status' => match (true) {
          $days < 1 => ['Today', 'today'],
          $days < 7 => ['This week', 'soon'],
          default => ['Scheduled', 'later'],
        },
      ];
    })->all();
  }

  /** The latest payout requests, newest first. */
  private function payouts(): array
  {
    $rows = Withdraw::query()->latest('id')->limit(5)->get(['id', 'withdraw_id', 'organizer_id', 'amount', 'status', 'created_at', 'reviewed_at', 'paid_at']);
    $names = $this->organisers($rows->pluck('organizer_id')->filter()->all());
    $labels = [
      Withdraw::STATUS_PENDING => ['Pending', 'pending'],
      Withdraw::STATUS_PAID => ['Paid', 'paid'],
      Withdraw::STATUS_REJECTED => ['Declined', 'declined'],
      Withdraw::STATUS_HELD => ['On hold', 'held'],
      Withdraw::STATUS_PROCESSING => ['Processing', 'processing'],
    ];

    return $rows->map(fn ($row) => [
      'id' => (int) $row->id,
      'ref' => (string) ($row->withdraw_id ?: '#' . $row->id),
      'search' => (string) $row->withdraw_id,
      'organiser' => $names[$row->organizer_id] ?? __('Organiser #:id', ['id' => $row->organizer_id]),
      'amount' => round((float) $row->amount, 2),
      'requested' => Carbon::parse($row->created_at)->format('j M Y'),
      'processed' => ($row->paid_at ?? $row->reviewed_at) ? Carbon::parse($row->paid_at ?? $row->reviewed_at)->format('j M Y') : null,
      'status' => $labels[(int) $row->status] ?? ['Unknown', 'pending'],
    ])->all();
  }
}
