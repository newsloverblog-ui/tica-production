<?php

namespace App\Services\TicaUi;

use App\Models\Event\Booking;
use App\Models\Event\BookingTicket;
use App\Models\Event\Coupon;
use App\Models\Event\Ticket;
use App\Models\Event\TicketContent;
use App\Models\Language;
use App\Models\Organizer;
use App\Models\OrganizerInfo;
use App\Models\OrganizerPayoutAccount;
use App\Models\OrganizerTeamMember;
use App\Models\TicaTrackingLink;
use App\Models\TicaPromotionCampaign;
use App\Models\TicaPromotionPlan;
use App\Models\TicaTrackingPixel;
use App\Models\Withdraw;
use App\Models\WithdrawPaymentMethod;
use App\Support\TicaCurrency;
use App\Support\EventFinancialBreakdown;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Everything the TICA design's organiser workspace shows, built from the
 * organiser's real events, orders, balance, payouts, codes, links and team.
 */
class OrganizerWorkspace
{
  public const LOGIN_DESTINATION = 'organizer.workspace_login_destination';

  public const PREFERENCE_DEFAULTS = [
    'buyers_pay_fee' => true,
    'show_remaining' => true,
    'waitlist' => true,
    'transfers' => true,
    'daily_summary' => true,
    'payout_sms' => false,
  ];

  public function __construct(private Language $language)
  {
  }

  public function build(Organizer $organizer, string $role): array
  {
    $catalog = new EventCatalog($this->language);
    $events = $catalog->forOrganizer((int) $organizer->id);
    $eventIds = $events->pluck('id')->all();
    $info = OrganizerInfo::query()->where('organizer_id', $organizer->id)->where('language_id', $this->language->id)->first()
      ?: OrganizerInfo::query()->where('organizer_id', $organizer->id)->first();
    $name = $info?->name ?: (string) $organizer->username;
    $account = OrganizerPayoutAccount::query()->where('organizer_id', $organizer->id)->where('is_default', true)->latest('id')->first();
    $now = now();

    $revenueByEvent = $this->revenueByEvent((int) $organizer->id);
    $recentBookings = $this->recentBookings((int) $organizer->id);
    $eventRows = $events->map(fn ($event) => $this->eventRow($event, $revenueByEvent->get($event['id'], 0.0)))->values();
    $upcoming = $eventRows->filter(fn ($row) => $row['state'] === 'up' && $row['status'] !== 'Cancelling')->sortBy('ts')->values();
    $metrics = (new OrganizerOverviewMetrics())->build((int) $organizer->id, $eventIds, (float) $organizer->amount);

    return [
      'role' => $role,
      'permissions' => \App\Support\TeamPermissions::permissionsFor($role),
      'roleSummaries' => config('tica_team.role_summaries'),
      'registrationForms' => $this->registrationForms($organizer),
      'org' => [
        'name' => $name,
        'initials' => $this->initials($name),
        'avatar' => $organizer->avatar_url,
        'verified' => $organizer->kyc_status === 'verified',
        'owner' => (string) ($organizer->verified_legal_name ?: $info?->designation ?: $name),
      ],
      'setup' => [
        'identity' => $organizer->kyc_status === 'verified',
        'published' => $events->contains(fn ($event) => $event['status'] === 1),
        'payout' => (bool) ($account && $account->status === 'verified'),
        'kycUrl' => route('organizer.kyc.show'),
      ],
      'kpis' => $metrics['14'],
      'kpisByRange' => $metrics,
      'chart' => $this->chart($eventIds, (int) $organizer->id),
      'account' => $this->accountTotals($organizer, $eventIds),
      'next' => $upcoming->first(),
      'events' => $eventRows->all(),
      'orders' => $recentBookings->map(fn ($b) => [
        'name' => trim($b->fname . ' ' . $b->lname),
        'tickets' => $this->ticketSummary($b),
        'amount' => EventFinancialBreakdown::fromBooking($b)['organizer_revenue'],
        'cur' => $this->cur($b->currencyText),
        'ago' => Carbon::parse($b->created_at)->diffForHumans(),
        'url' => route('organizer.event_booking.details', ['id' => $b->id]),
      ])->values()->all(),
      'audience' => $this->audience((int) $organizer->id),
      'ticketing' => $this->ticketing((int) $organizer->id),
      'payouts' => $this->payouts($organizer, $account),
      'codes' => $this->codes((int) $organizer->id),
      'links' => $this->links((int) $organizer->id),
      'promotionPlans' => $this->promotionPlans(),
      'promotions' => $this->promotions((int) $organizer->id),
      'promotionStats' => $this->promotionStats((int) $organizer->id),
      'trackingPixels' => $this->trackingPixels((int) $organizer->id),
      'team' => $this->team($organizer, $name),
      'profile' => [
        'instagram' => (string) (((array) json_decode((string) ($organizer->preferences ?? ''), true))['instagram'] ?? ''),
        'tiktok' => (string) (((array) json_decode((string) ($organizer->preferences ?? ''), true))['tiktok'] ?? ''),
        'youtube' => (string) (((array) json_decode((string) ($organizer->preferences ?? ''), true))['youtube'] ?? ''),
        'website' => (string) (((array) json_decode((string) ($organizer->preferences ?? ''), true))['website'] ?? ''),
        'photoUrl' => $organizer->avatar_url,
        'name' => $name,
        'about' => (string) ($info?->details ?? ''),
        'email' => (string) $organizer->email,
        'username' => (string) $organizer->username,
        'country' => (string) ($info?->country ?? ''),
        'city' => (string) ($info?->city ?? ''),
        'state' => (string) ($info?->state ?? ''),
        'zipCode' => (string) ($info?->zip_code ?? ''),
        'address' => (string) ($info?->address ?? ''),
        'phone' => (string) ($organizer->phone ?? ''),
        'facebook' => (string) ($organizer->facebook ?? ''),
        'twitter' => (string) ($organizer->twitter ?? ''),
        'linkedin' => (string) ($organizer->linkedin ?? ''),
      ],
      'prefs' => array_merge(self::PREFERENCE_DEFAULTS, ['buyers_pay_fee' => \App\Support\TicaPlatform::all()['default_fee_payer'] === 'buyer'], (array) json_decode((string) ($organizer->preferences ?? ''), true)),
      'generatedAt' => $now->toIso8601String(),
    ];
  }

  /** Net revenue by event without hydrating every historical booking. */
  private function revenueByEvent(int $organizerId): Collection
  {
    return Booking::query()
      ->where('organizer_id', $organizerId)
      ->whereIn('paymentStatus', ['completed', 'free'])
      ->selectRaw('event_id, SUM('.EventFinancialBreakdown::bookingOrganizerRevenueSql().') as revenue')
      ->groupBy('event_id')
      ->pluck('revenue', 'event_id')
      ->map(fn ($value) => round((float) $value, 2));
  }

  /** Only the five rows rendered by the overview are loaded. */
  private function recentBookings(int $organizerId): Collection
  {
    return Booking::query()
      ->where('organizer_id', $organizerId)
      ->whereIn('paymentStatus', ['completed', 'free'])
      ->latest('id')
      ->limit(5)
      ->get(['id', 'event_id', 'fname', 'lname', 'email', 'price', 'tax', 'commission', 'quantity', 'variation', 'created_at', 'paymentStatus', 'tracking_link_id', 'currencyText']);
  }

  private function ticketing(int $organizerId): array
  {
    $empty = [
      'summary' => ['inventory' => 0, 'sold' => 0, 'checkedIn' => 0, 'available' => 0, 'revenue' => 0, 'numbered' => 0, 'seated' => 0, 'cancelled' => 0],
      'categories' => [],
    ];
    if (!Schema::hasTable('booking_tickets') || !Schema::hasColumn('booking_tickets', 'ticket_number')) {
      return $empty;
    }

    $tickets = Ticket::query()
      ->join('events', 'events.id', '=', 'tickets.event_id')
      ->where('events.organizer_id', $organizerId)
      ->whereNull('tickets.deleted_at')
      ->orderByDesc('events.id')
      ->orderBy('tickets.id')
      ->get(['tickets.*']);
    if ($tickets->isEmpty()) return $empty;

    $ticketIds = $tickets->pluck('id');
    $titles = TicketContent::query()->whereIn('ticket_id', $ticketIds)->orderBy('language_id')->get()
      ->unique('ticket_id')->pluck('title', 'ticket_id');
    $events = DB::table('event_contents')->whereIn('event_id', $tickets->pluck('event_id'))->orderBy('language_id')
      ->get(['event_id', 'title'])->unique('event_id')->pluck('title', 'event_id');
    $units = BookingTicket::query()->whereIn('ticket_id', $ticketIds)
      ->selectRaw("ticket_id, COUNT(*) as allocated, SUM(CASE WHEN status IN ('issued','checked_in') THEN 1 ELSE 0 END) as sold, SUM(CASE WHEN status = 'checked_in' THEN 1 ELSE 0 END) as checked_in, SUM(CASE WHEN status IN ('refunded','revoked') THEN 1 ELSE 0 END) as cancelled, SUM(CASE WHEN ticket_number IS NOT NULL THEN 1 ELSE 0 END) as numbered, SUM(CASE WHEN seat_id IS NOT NULL THEN 1 ELSE 0 END) as seated")
      ->groupBy('ticket_id')->get()->keyBy('ticket_id');
    $revenue = BookingTicket::query()
      ->join('bookings', 'bookings.id', '=', 'booking_tickets.booking_id')
      ->whereIn('booking_tickets.ticket_id', $ticketIds)
      ->whereIn('bookings.paymentStatus', ['completed', 'free', '1'])
      ->whereIn('booking_tickets.status', ['issued', 'checked_in'])
      ->selectRaw('booking_tickets.ticket_id, SUM(('.EventFinancialBreakdown::bookingOrganizerRevenueSql('bookings').') / NULLIF(bookings.quantity, 0)) as total')
      ->groupBy('booking_tickets.ticket_id')->pluck('total', 'ticket_id');

    $categories = $tickets->map(function (Ticket $ticket) use ($titles, $events, $units, $revenue): array {
      $unit = $units->get($ticket->id);
      // Group tickets issue one pass per person; sold counts tickets.
      $sold = (int) ceil((int) ($unit->sold ?? 0) / $ticket->admitsPerTicket());
      $available = $ticket->ticket_available_type === 'limited' ? max(0, (int) $ticket->ticket_available) : null;
      return [
        'id' => (int) $ticket->id,
        'eventId' => (int) $ticket->event_id,
        'event' => (string) ($events[$ticket->event_id] ?? 'Event'),
        'name' => (string) ($titles[$ticket->id] ?? $ticket->title ?: 'Ticket'),
        'inventory' => $available === null ? null : $available + $sold,
        'sold' => $sold,
        'admits' => $ticket->admitsPerTicket(),
        'checkedIn' => (int) ($unit->checked_in ?? 0),
        'available' => $available,
        'revenue' => round((float) ($revenue[$ticket->id] ?? 0), 2),
        'numbered' => (int) ($unit->numbered ?? 0),
        'seated' => (int) ($unit->seated ?? 0),
        'cancelled' => (int) ($unit->cancelled ?? 0),
        'status' => (string) ($ticket->sales_status ?: 'on_sale'),
        'seatingMode' => (string) ($ticket->seating_mode ?: 'general_admission'),
        'prefix' => (string) ($ticket->number_prefix ?: ''),
      ];
    })->values();
    $limited = $categories->whereNotNull('inventory');

    return [
      'summary' => [
        'inventory' => (int) $limited->sum('inventory'),
        'sold' => (int) $categories->sum('sold'),
        'checkedIn' => (int) $categories->sum('checkedIn'),
        'available' => (int) $limited->sum('available'),
        'revenue' => round((float) $categories->sum('revenue'), 2),
        'numbered' => (int) $categories->sum('numbered'),
        'seated' => (int) $categories->sum('seated'),
        'cancelled' => (int) $categories->sum('cancelled'),
      ],
      'categories' => $categories->all(),
    ];
  }

  /** Aggregate buyer activity without exposing customer records in overview data. */
  private function audience(int $organizerId): array
  {
    $base = Booking::query()
      ->where('organizer_id', $organizerId)
      ->whereIn('paymentStatus', ['completed', 'free'])
      ->whereNotNull('email')
      ->where('email', '!=', '');
    $grouped = fn ($query) => $query->selectRaw('LOWER(email) AS normalized_email')->groupByRaw('LOWER(email)');
    $repeat = (clone $base)->selectRaw('LOWER(email) AS normalized_email, COUNT(*) AS purchases')
      ->groupByRaw('LOWER(email)')->havingRaw('COUNT(*) > 1');

    return [
      'customers' => (int) DB::query()->fromSub($grouped(clone $base), 'audience_customers')->count(),
      'active30' => (int) DB::query()->fromSub($grouped((clone $base)->where('created_at', '>=', now()->subDays(29)->startOfDay())), 'audience_recent')->count(),
      'repeat' => (int) DB::query()->fromSub($repeat, 'audience_repeat')->count(),
    ];
  }

  private function eventRow(array $event, float $revenue): array
  {
    $sold = collect($event['tiers'])->sum(fn ($tier) => $tier[3] - $tier[2]);
    $unlimited = $event['unlimited'] || collect($event['tierInfo'])->contains(fn ($info) => $info['unlimited']);
    $cap = $unlimited ? null : collect($event['tiers'])->sum(fn ($tier) => $tier[3]);
    $ended = $event['endTs'] < now()->getTimestampMs();
    $state = match (true) {
      $event['archived'] => 'archived',
      $event['lifecycle'] === 'cancelled' => 'past',
      $event['lifecycle'] === 'cancellation_pending' => $ended ? 'past' : 'up',
      default => $event['status'] !== 1 ? 'draft' : ($ended ? 'past' : 'up'),
    };
    $status = match (true) {
      $state === 'archived' => 'Archived',
      $event['lifecycle'] === 'cancelled' => 'Cancelled',
      $event['lifecycle'] === 'cancellation_pending' => 'Cancelling',
      $state === 'draft' => 'Draft',
      $ended => 'Ended',
      $event['salesClosed'] => 'Sales paused',
      default => 'On sale',
    };

    return [
      'id' => $event['id'],
      'slug' => $event['slug'],
      'publicPath' => $event['publicPath'],
      'name' => $event['name'],
      'art' => $event['art'],
      'ts' => $event['ts'],
      'date' => $event['day'] . ' ' . $event['mon'] . ' ' . $event['y'] . ', ' . $event['time'],
      'day' => (int) $event['day'],
      'mon' => $event['mon'],
      'y' => $event['y'],
      'time' => $event['time'],
      'venue' => $event['venue'],
      'city' => $event['city'],
      'mode' => $event['mode'] === 'online' ? 'Online' : ($event['mode'] === 'hybrid' ? 'Both' : 'In person'),
      'state' => $state,
      'status' => $status,
      'canCancel' => !$event['archived'] && ($state === 'up' || $event['lifecycle'] === 'cancellation_pending'),
      'canArchive' => !$event['archived'] && in_array($event['lifecycle'], ['scheduled', 'cancelled'], true),
      'isCancelled' => $event['lifecycle'] === 'cancelled',
      'canUncancel' => !$event['archived'] && $event['lifecycle'] === 'cancelled' && $sold === 0,
      'canUnpublish' => !$event['archived'] && $state === 'up' && $event['lifecycle'] === 'scheduled' && $sold === 0,
      'sold' => $sold,
      'cap' => $cap,
      'revenue' => $revenue,
      'cur' => $event['cur'],
      'regMode' => $event['regMode'],
      'payer' => $event['absorb'] ? 'me' : 'buyer',
      'visibility' => $event['visibility'],
      'showRemaining' => !$event['hideStock'],
      'waitlist' => $event['waitlist'],
      'transfers' => $event['transfers'],
      'refund' => $event['refundRule'],
      'platform' => $event['platform'],
      'reveal' => $event['revealMinutes'],
      'tiers' => collect($event['tiers'])->map(fn ($tier, $i) => [
        'id' => $event['tierInfo'][$i]['ticketId'],
        'variation' => $event['tierInfo'][$i]['variation'],
        'name' => $tier[0],
        'price' => $tier[1],
        'sold' => $tier[3] - $tier[2],
        'total' => $event['tierInfo'][$i]['unlimited'] ? null : $tier[3],
        'seatingMode' => (string) ($event['tierInfo'][$i]['seatingMode'] ?? 'general_admission'),
      ])->values()->all(),
      'url' => $event['url'],
      'editUrl' => url('/create/' . $event['id']),
      'registrationUrl' => $event['regMode'] === 'corporate' ? route('organizer.event.registrations.index', ['event_id' => $event['id']]) : null,
    ];
  }

  /** Tickets issued per day: the last 14 days, the last 30 days and every month. */
  /**
   * The figures from Tica's earlier organiser dashboard: balance, event,
   * booking and transaction totals, and this year's income and bookings by
   * month (completed bookings, ticket sales in the base currency).
   */
  private function accountTotals(Organizer $organizer, array $eventIds): array
  {
    $year = (int) now()->format('Y');
    $monthly = Booking::query()
      ->where('organizer_id', $organizer->id)
      ->whereIn('paymentStatus', ['completed', 'free', '1'])
      ->whereYear('created_at', $year)
      ->get(['price', 'commission', 'created_at', 'currencyText', 'paymentStatus']);
    $income = array_fill(1, 12, 0.0);
    $bookings = array_fill(1, 12, 0);
    foreach ($monthly as $booking) {
      $month = (int) Carbon::parse($booking->created_at)->format('n');
      if ($booking->paymentStatus === 'completed' && TicaCurrency::isBase($booking->currencyText)) {
        $income[$month] = round(
          $income[$month] + EventFinancialBreakdown::fromBooking($booking)['organizer_revenue'],
          2
        );
      }
      $bookings[$month]++;
    }

    return [
      'year' => $year,
      'balance' => round((float) $organizer->amount, 2),
      'events' => count($eventIds),
      'bookings' => Booking::query()->where('organizer_id', $organizer->id)->count(),
      'transactions' => \App\Models\Transaction::query()->where('organizer_id', $organizer->id)->count(),
      'income' => array_values($income),
      'monthlyBookings' => array_values($bookings),
    ];
  }

  /**
   * Sales over time: [label, tickets, revenue] per day for the last 14 and
   * 30 days, and per month for all time. Revenue is completed paid bookings
   * in the base currency, the same rule as the revenue figure above it.
   */
  private function chart(array $eventIds, int $organizerId = 0): array
  {
    $pg = DB::getDriverName() === 'pgsql';
    $monthExpr = fn (string $col) => $pg ? "TO_CHAR({$col}, 'YYYY-MM')" : (DB::getDriverName() === 'sqlite' ? "strftime('%Y-%m', {$col})" : "DATE_FORMAT({$col}, '%Y-%m')");
    $since = now()->subDays(29)->startOfDay();
    $daily = $monthly = [];
    if ($eventIds !== []) {
      $daily = BookingTicket::query()->whereIn('event_id', $eventIds)->whereNull('revoked_at')
        ->where('created_at', '>=', $since)
        ->selectRaw('DATE(created_at) as day, count(*) as total')->groupBy('day')->pluck('total', 'day')->all();
      $monthly = BookingTicket::query()->whereIn('event_id', $eventIds)->whereNull('revoked_at')
        ->selectRaw($monthExpr('created_at') . ' as month, count(*) as total')
        ->groupByRaw($monthExpr('created_at'))->pluck('total', 'month')->all();
    }
    $paid = fn () => Booking::query()->where('organizer_id', $organizerId)->where('paymentStatus', 'completed')
      ->where(fn ($q) => $q->whereNull('currencyText')->orWhere('currencyText', '')->orWhere('currencyText', TicaCurrency::base()));
    $revenueSql = EventFinancialBreakdown::bookingOrganizerRevenueSql();
    $dailyRevenue = $organizerId ? $paid()->where('created_at', '>=', $since)
      ->selectRaw("DATE(created_at) as day, COALESCE(SUM({$revenueSql}), 0) as total")->groupBy('day')->pluck('total', 'day')->all() : [];
    $monthlyRevenue = $organizerId ? $paid()
      ->selectRaw($monthExpr('created_at') . " as month, COALESCE(SUM({$revenueSql}), 0) as total")
      ->groupByRaw($monthExpr('created_at'))->pluck('total', 'month')->all() : [];
    $months = array_unique(array_merge(array_keys($monthly), array_keys($monthlyRevenue)));
    sort($months);

    return [
      '14' => $this->days($daily, 14, $dailyRevenue),
      '30' => $this->days($daily, 30, $dailyRevenue),
      'all' => array_map(fn ($month) => [Carbon::parse($month . '-01')->format('M Y'), (int) ($monthly[$month] ?? 0), round((float) ($monthlyRevenue[$month] ?? 0), 2)], $months),
    ];
  }

  private function days(array $daily, int $count, array $revenue = []): array
  {
    $rows = [];
    for ($i = $count - 1; $i >= 0; $i--) {
      $day = now()->subDays($i);
      $key = $day->toDateString();
      $rows[] = [$day->format('j M'), (int) ($daily[$key] ?? 0), round((float) ($revenue[$key] ?? 0), 2)];
    }

    return $rows;
  }


  private function ticketSummary(Booking $booking): string
  {
    $selection = json_decode((string) $booking->variation, true);
    if (is_array($selection) && $selection !== []) {
      return collect($selection)->map(fn ($line) => (int) ($line['qty'] ?? 0) . ' x ' . ($line['name'] ?? 'Ticket'))->implode(', ');
    }

    return (int) $booking->quantity . ' x ' . __('Ticket');
  }

  private function payouts(Organizer $organizer, ?OrganizerPayoutAccount $account): array
  {
    $withdrawals = Withdraw::query()->where('organizer_id', $organizer->id)->latest('id')->limit(50)->get();
    $method = WithdrawPaymentMethod::query()->where('status', 1)->orderByRaw("CASE WHEN LOWER(name) LIKE '%bank%' THEN 0 ELSE 1 END")->orderBy('id')->first();
    $label = fn (Withdraw $w) => match ((int) $w->status) {
      Withdraw::STATUS_PENDING => 'Requested',
      Withdraw::STATUS_HELD => 'On hold',
      Withdraw::STATUS_PROCESSING => 'Sending',
      Withdraw::STATUS_PAID => 'Paid',
      default => 'Declined',
    };

    return [
      'available' => round((float) $organizer->amount, 2),
      'pending' => round((float) $withdrawals->filter(fn ($w) => in_array((int) $w->status, [Withdraw::STATUS_PENDING, Withdraw::STATUS_HELD, Withdraw::STATUS_PROCESSING], true))->sum(fn ($w) => (float) $w->amount), 2),
      'paid' => round((float) Withdraw::query()->where('organizer_id', $organizer->id)->where('status', Withdraw::STATUS_PAID)->sum('payable_amount'), 2),
      'schedule' => (string) ($organizer->payout_schedule ?? 'manual'),
      'currencies' => DB::table('organizer_currency_balances')->where('organizer_id', $organizer->id)->where('amount', '!=', 0)->orderBy('currency')->get()
        ->map(fn ($row) => ['code' => $row->currency, 'amount' => round((float) $row->amount, 2), 'cur' => $this->cur($row->currency)])->values()->all(),
      'kyc' => (string) ($organizer->kyc_status ?? ''),
      'account' => $account ? [
        'name' => (string) $account->resolved_account_name,
        'bank' => (string) $account->bank_name,
        'last4' => (string) $account->account_last4,
        'verified' => $account->status === 'verified',
        'held' => $account->hold_until && now()->lt($account->hold_until),
        'status' => (string) $account->status,
      ] : null,
      // A new account whose bank name didn't match, waiting for TICA to review it.
      'review' => ($review = OrganizerPayoutAccount::query()->where('organizer_id', $organizer->id)->whereIn('status', ['needs_review', 'rejected'])->where('updated_at', '>=', now()->subDays(30))->latest('id')->first()) ? [
        'name' => (string) $review->resolved_account_name,
        'bank' => (string) $review->bank_name,
        'last4' => (string) $review->account_last4,
        'status' => (string) $review->status,
        'reason' => (string) ($review->review_reason ?? ''),
      ] : null,
      // An account given with the identity check, waiting for the approval.
      'staged' => ($staged = OrganizerPayoutAccount::query()->where('organizer_id', $organizer->id)->whereIn('status', ['pending_kyc', 'name_mismatch'])->latest('id')->first()) ? [
        'name' => (string) $staged->resolved_account_name,
        'bank' => (string) $staged->bank_name,
        'last4' => (string) $staged->account_last4,
        'status' => (string) $staged->status,
      ] : null,
      'method' => $method ? [
        'id' => (int) $method->id,
        'min' => (float) $method->min_limit,
        'max' => (float) $method->max_limit,
        'fixed' => (float) $method->fixed_charge,
        'percent' => (float) $method->percentage_charge,
      ] : null,
      'history' => $withdrawals->map(fn (Withdraw $w) => [
        'date' => Carbon::parse($w->created_at)->format('j M Y'),
        'ref' => (string) ($w->payout_reference ?: $w->withdraw_id),
        'amount' => round((float) $w->amount, 2),
        'to' => $this->payoutDestination($w),
        'status' => $label($w),
      ])->values()->all(),
    ];
  }

  private function payoutDestination(Withdraw $withdrawal): string
  {
    $fields = json_decode((string) $withdrawal->feilds, true) ?: [];
    $bank = (string) ($fields['bank_name'] ?? '');
    $last4 = (string) ($fields['account_last4'] ?? '');

    return trim($bank . ($last4 !== '' ? ' •••• ' . $last4 : ''));
  }

  private function codes(int $organizerId): array
  {
    if (!Schema::hasColumn('coupons', 'organizer_id')) {
      return [];
    }

    $sales = Schema::hasColumn('bookings', 'coupon_id')
      ? Booking::query()->where('organizer_id', $organizerId)->whereNotNull('coupon_id')->whereIn('paymentStatus', ['completed', 'free'])
        ->selectRaw('coupon_id, SUM(quantity) as tickets, SUM('.EventFinancialBreakdown::bookingOrganizerRevenueSql().') as revenue')->groupBy('coupon_id')->get()->keyBy('coupon_id')
      : collect();
    return Coupon::query()->where('organizer_id', $organizerId)->latest('id')->get()->map(function (Coupon $coupon) use ($sales) {
      $events = json_decode((string) $coupon->events, true) ?: [];
      $ended = $coupon->end_date && Carbon::parse($coupon->end_date)->endOfDay()->isPast();
      $usedUp = $coupon->max_uses !== null && (int) $coupon->used_count >= (int) $coupon->max_uses;

      return [
        'id' => (int) $coupon->id,
        'code' => (string) $coupon->code,
        'label' => $coupon->type === 'percentage' ? rtrim(rtrim(number_format((float) $coupon->value, 2), '0'), '.') . '% off' : 'fixed:' . (float) $coupon->value,
        'scope' => $events === [] ? 'All your events' : count($events) . (count($events) === 1 ? ' event' : ' events'),
        'used' => (int) $coupon->used_count,
        'max' => $coupon->max_uses !== null ? (int) $coupon->max_uses : null,
        'active' => (bool) $coupon->is_active && !$ended && !$usedUp,
        'minimum' => (float) ($coupon->minimum_purchase ?? 0),
        'ends' => $coupon->end_date ? Carbon::parse($coupon->end_date)->format('j M Y') : null,
        'tickets' => (int) optional($sales->get($coupon->id))->tickets,
        'revenue' => round((float) optional($sales->get($coupon->id))->revenue, 2),
        // For editing: the raw values behind the labels above.
        'type' => (string) $coupon->type,
        'value' => (float) $coupon->value,
        'eventId' => count($events) === 1 ? (int) $events[0] : null,
        'endsIso' => $coupon->end_date ? Carbon::parse($coupon->end_date)->toDateString() : null,
        'paused' => !(bool) $coupon->is_active,
        'status' => !$coupon->is_active ? 'Paused' : ($ended ? 'Ended' : ($usedUp ? 'Used up' : 'Active')),
      ];
    })->values()->all();
  }

  private function links(int $organizerId): array
  {
    $sales = Schema::hasColumn('bookings', 'tracking_link_id')
      ? Booking::query()->where('organizer_id', $organizerId)->whereNotNull('tracking_link_id')->whereIn('paymentStatus', ['completed', 'free'])
        ->selectRaw('tracking_link_id, SUM(quantity) as total, SUM('.EventFinancialBreakdown::bookingOrganizerRevenueSql().') as revenue, COUNT(*) as conversions')->groupBy('tracking_link_id')->get()->keyBy('tracking_link_id')
      : collect();

    return TicaTrackingLink::query()->where('organizer_id', $organizerId)->orderBy('id')->get()->map(fn (TicaTrackingLink $link) => [
      'id' => (int) $link->id,
      'name' => $link->name,
      'code' => $link->code,
      'eventId' => $link->event_id ? (int) $link->event_id : null,
      'clicks' => (int) $link->clicks,
      'sales' => (int) optional($sales->get($link->id))->total,
      'conversions' => (int) optional($sales->get($link->id))->conversions,
      'revenue' => round((float) optional($sales->get($link->id))->revenue, 2),
      'conversionRate' => $link->clicks > 0 ? round(((int) optional($sales->get($link->id))->conversions / $link->clicks) * 100, 1) : 0,
      'channel' => (string) ($link->channel ?: ''),
      'influencer' => (string) ($link->influencer ?: ''),
      'active' => (bool) $link->is_active,
    ])->values()->all();
  }

  private function promotionPlans(): array
  {
    if (!Schema::hasTable('tica_promotion_plans')) {
      return [];
    }

    return TicaPromotionPlan::query()->published()->orderBy('price')->get()->map(function (TicaPromotionPlan $plan): array {
      $limit = (int) ($plan->max_concurrent ?: $plan->capacity ?: 0);
      $reserved = $limit > 0 ? TicaPromotionCampaign::query()->where('plan_id', $plan->id)
        ->whereIn('status', ['pending_review', 'approved', 'scheduled', 'active', 'paused', 'cancellation_requested'])
        ->where('starts_at', '<', now()->addDays((int) $plan->duration_days))->where('ends_at', '>', now())->count() : 0;
      return [
      'id' => (int) $plan->id,
      'name' => (string) $plan->name,
      'placement' => (string) $plan->placement,
      'description' => (string) $plan->description,
      'price' => (float) $plan->price,
      'currency' => (string) $plan->currency,
      'days' => (int) $plan->duration_days,
      'type' => (string) ($plan->type ?: $plan->placement),
      'benefits' => array_values($plan->benefits ?: []),
      'placements' => $plan->includedPlacements(),
      'placementLabels' => array_map([TicaPromotionPlan::class, 'placementLabel'], $plan->includedPlacements()),
      'eligibility' => $plan->eligibility ?: [],
      'approvalRequired' => (bool) $plan->approval_required,
      'capacity' => $plan->max_concurrent ?: $plan->capacity,
      'availableUntil' => $plan->available_until?->format('j M Y'),
      'availableSlots' => $limit > 0 ? max(0, $limit - $reserved) : null,
    ];
    })->values()->all();
  }

  private function promotions(int $organizerId): array
  {
    if (!Schema::hasTable('tica_promotion_campaigns')) {
      return [];
    }

    return TicaPromotionCampaign::query()->with(['plan:id,name,placement,type', 'event.information'])->where('organizer_id', $organizerId)->latest('id')->limit(50)->get()->map(fn (TicaPromotionCampaign $campaign) => [
      'id' => (int) $campaign->id,
      'eventId' => (int) $campaign->event_id,
      'event' => (string) (optional(optional($campaign->event)->information)->title ?: 'Event'),
      'plan' => (string) optional($campaign->plan)->name,
      'placement' => (string) optional($campaign->plan)->placement,
      'status' => (string) $campaign->status,
      'reference' => (string) $campaign->reference,
      'paymentStatus' => (string) $campaign->payment_status,
      'paymentReference' => (string) ($campaign->payment_reference ?: ''),
      'price' => (float) $campaign->price,
      'currency' => (string) $campaign->currency,
      'starts' => $campaign->starts_at?->format('j M Y'),
      'ends' => $campaign->ends_at?->format('j M Y'),
      'impressions' => (int) $campaign->impressions,
      'clicks' => (int) $campaign->clicks,
      'tickets' => (int) $campaign->attributed_tickets,
      'revenue' => (float) $campaign->attributed_revenue,
      'ctr' => $campaign->click_through_rate,
      'conversionRate' => $campaign->conversion_rate,
      'adminNote' => (string) ($campaign->change_request ?: $campaign->admin_notes ?: ''),
      'canPay' => $campaign->status === 'pending_payment',
      'canCancel' => in_array($campaign->status, ['pending_payment', 'pending_review', 'approved', 'scheduled', 'active', 'rejected'], true),
    ])->values()->all();
  }

  private function promotionStats(int $organizerId): array
  {
    if (!Schema::hasTable('tica_promotion_campaigns')) return [];
    $base = TicaPromotionCampaign::query()->where('organizer_id', $organizerId);
    return [
      'active' => (clone $base)->where('status', 'active')->count(),
      'pending' => (clone $base)->whereIn('status', ['pending_payment', 'pending_review', 'approved', 'scheduled'])->count(),
      'completed' => (clone $base)->where('status', 'completed')->count(),
      'spent' => round((float) (clone $base)->where('payment_status', 'paid')->sum('price'), 2),
      'tickets' => (int) (clone $base)->sum('attributed_tickets'),
      'impressions' => (int) (clone $base)->sum('impressions'),
      'clicks' => (int) (clone $base)->sum('clicks'),
    ];
  }

  private function trackingPixels(int $organizerId): array
  {
    if (!Schema::hasTable('tica_tracking_pixels')) {
      return [];
    }

    return TicaTrackingPixel::query()->where('organizer_id', $organizerId)->latest('id')->get()->map(fn (TicaTrackingPixel $pixel) => [
      'id' => (int) $pixel->id,
      'provider' => (string) $pixel->provider,
      'identifier' => (string) $pixel->pixel_identifier,
      'label' => (string) $pixel->label,
      'status' => (string) $pixel->status,
    ])->values()->all();
  }

  private function team(Organizer $organizer, string $name): array
  {
    $members = OrganizerTeamMember::query()->where('organizer_id', $organizer->id)->where('status', '!=', 'removed')->orderBy('id')->get();
    $roles = ['manager' => 'Manager', 'finance' => 'Finance', 'gate' => 'Gate staff'];

    return array_merge([[
      'id' => null,
      'name' => (string) ($organizer->verified_legal_name ?: $name),
      'email' => (string) $organizer->email,
      'avatar' => $organizer->avatar_url,
      'role' => 'Owner',
      'scope' => 'You',
    ]], $members->map(fn (OrganizerTeamMember $member) => [
      'id' => (int) $member->id,
      'name' => (string) ($member->name ?: strstr($member->email, '@', true)),
      'email' => (string) $member->email,
      'role' => $roles[$member->role] ?? $member->role,
      'roleKey' => (string) $member->role,
      'scope' => $member->status === 'invited' ? 'Invite sent' : ($member->role === 'gate' && $member->event_ids ? count($member->event_ids) . ' event' . (count($member->event_ids) === 1 ? '' : 's') : ''),
    ])->all());
  }

  /** Formatting info for amounts in a currency; null means the base currency. */
  private function cur(?string $code): ?array
  {
    return TicaCurrency::isBase($code) ? null : ['code' => TicaCurrency::normalize($code), 'symbol' => TicaCurrency::symbol($code), 'position' => 'left'];
  }

  private function initials(string $name): string
  {
    $words = preg_split('/\s+/u', trim($name)) ?: [];
    $letters = array_map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)), array_slice($words, 0, 2));

    return implode('', $letters) ?: 'T';
  }

  /** The organiser's own form library, offered when creating an event. */
  private function registrationForms(Organizer $organizer): array
  {
    if (!Schema::hasTable('event_registration_forms') || !Schema::hasColumn('event_registration_forms', 'source_form_id')) {
      return [];
    }

    return \App\Models\EventRegistrationForm::query()
      ->whereNull('event_id')->where('organizer_id', $organizer->id)
      ->withCount('questions')->orderBy('name')->limit(100)->get()
      ->map(fn ($form) => ['id' => $form->public_id, 'name' => $form->name, 'fields' => (int) $form->questions_count, 'approval' => $form->approval_mode])
      ->all();
  }
}
