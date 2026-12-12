<?php

namespace App\Services\TicaUi;

use App\Models\Event;
use App\Models\Event\Booking;
use Carbon\Carbon;
use App\Models\Event\BookingTicket;
use App\Models\Event\TicketContent;
use App\Models\Event\Wishlist;
use App\Services\BookingCompletionUrlService;
use App\Services\BookingTicketDeliveryService;
use App\Models\Language;
use App\Models\OrganizerInfo;
use App\Models\OrganizerPayoutAccount;
use App\Services\TicketIssuanceService;
use App\Services\TicketDocumentService;
use App\Support\PublicImage;
use App\Support\TicaCurrency;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;

/** Builds window.TICA_DATA, the live data the design scripts read. */
class TicaUiPayload
{
  public function build(Language $language, string $path, ?array $event = null, array $extra = []): array
  {
    $catalog = new EventCatalog($language);
    $section = explode('/', $path)[0];
    $checkoutOnly = $section === 'checkout';
    $hasCatalog = !$checkoutOnly && (in_array($section, ['', 'discover', 'event', 'account'], true)
      || Auth::guard('customer')->check());
    $events = $hasCatalog ? $catalog->upcoming() : collect();
    if ($event) {
      // The page's own event carries details the list leaves out, such as the organiser's email.
      $events = $events->contains(fn ($item) => $item['id'] === $event['id'])
        ? $events->map(fn ($item) => $item['id'] === $event['id'] ? $event : $item)
        : $events->push($event);
    }

    $account = $checkoutOnly ? null : $this->account($catalog, $events);
    $organizer = Auth::guard('organizer')->user();
    $dashboard = $organizer && in_array($section, ['dashboard', 'create', 'checkin'], true)
      ? (new OrganizerWorkspace($language))->build($organizer, (string) (Session::get('tica_team_member.role') ?: 'owner'))
      : null;

    return $extra + [
      'dashboard' => $dashboard,
      'gate' => $section === 'checkin' ? $this->gate($language) : null,
      'path' => $path,
      'events' => $events->values()->all(),
      'hasCatalog' => $hasCatalog,
      'checkoutOnly' => $checkoutOnly,
      'account' => $account,
      'categories' => $checkoutOnly ? [] : $catalog->categories(),
      'currency' => $catalog->currency(forCheckout: $checkoutOnly),
      'user' => $this->customer(),
      'organizer' => $this->organizer($language),
      'ticketTypeLimit' => (int) config('tickets.max_types_per_event', 50),
      'ticketTypePresets' => array_values((array) config('tickets.type_presets', [])),
      'csrf' => csrf_token(),
      'googleSignIn' => \App\Http\Controllers\FrontEnd\SocialSignInController::googleReady(),
      'routes' => $this->routes(),
      'flash' => array_filter([
        'success' => Session::get('success'),
        'error' => Session::get('error') ?: Session::get('alert') ?: (Session::get('alert-type') === 'error' ? Session::get('message') : null),
        'message' => Session::get('alert-type') === 'success' ? Session::get('message') : null,
        'switch_role' => in_array(Session::get('switch_role'), ['org', 'att'], true) ? Session::get('switch_role') : null,
      ]),
    ];
  }

  /**
   * The signed-in attendee's orders and saved events. Events no longer on
   * sale travel separately so they never appear in Discover listings.
   */
  private function account(EventCatalog $catalog, \Illuminate\Support\Collection $events): ?array
  {
    $customer = Auth::guard('customer')->user();
    if (!$customer) {
      return null;
    }

    $heldTicket = fn ($query) => $query->where(fn ($owner) => $owner
      ->whereNull('holder_customer_id')->orWhere('holder_customer_id', $customer->id));
    $customerOrders = Booking::query()
      ->where('customer_id', $customer->id)
      ->whereIn('paymentStatus', ['completed', 'free']);
    $bookings = (clone $customerOrders)
      ->with(['organizer:id,email', 'event:event_id,title'])
      ->withCount([
        'ticketUnits',
        'ticketUnits as ready_ticket_count' => fn ($query) => $heldTicket($query)->where('status', 'issued'),
      ])
      ->withExists(['ticketUnits as attended' => fn ($query) => $heldTicket($query)->whereNotNull('checked_in_at')])
      ->latest('id')
      ->limit(100)
      ->get();
    $received = BookingTicket::query()
      ->where('holder_customer_id', $customer->id)
      ->where('status', 'issued')
      ->whereHas('booking', fn ($booking) => $booking
        ->where(fn ($buyer) => $buyer->whereNull('customer_id')->orWhere('customer_id', '!=', $customer->id))
        ->whereIn('paymentStatus', ['completed', 'free', '1']))
      ->latest('id')->limit(100)->get();
    $organizerBooking = $bookings->first(fn (Booking $booking) => $booking->organizer
      && filter_var($booking->organizer->email, FILTER_VALIDATE_EMAIL));
    $saved = Wishlist::query()->where('customer_id', $customer->id)->pluck('event_id')->map(fn ($id) => (int) $id)->all();
    $known = $events->keyBy('id');
    $other = [];
    $eventIds = $bookings->pluck('event_id')->merge($received->pluck('event_id'))->merge($saved)->map(fn ($id) => (int) $id)->unique();
    foreach ($eventIds as $eventId) {
      if (!$known->has($eventId) && ($event = $catalog->find($eventId))) {
        $other[$eventId] = $event;
      }
    }
    $slugOf = fn (int $id) => ($known->get($id) ?? $other[$id] ?? null)['slug'] ?? null;
    $urls = app(BookingCompletionUrlService::class);
    $paymentStatus = $customerOrders->getQuery()->getGrammar()->wrap('paymentStatus');
    $orderTotals = (clone $customerOrders)
      ->select('currencyText')
      ->selectRaw('COUNT(*) as orders')
      ->selectRaw("SUM(CASE WHEN {$paymentStatus} = ? OR COALESCE(price, 0) + COALESCE(tax, 0) <= COALESCE(refunded_amount, 0)
        THEN 0 ELSE COALESCE(price, 0) + COALESCE(tax, 0) - COALESCE(refunded_amount, 0) END) as spent", ['free'])
      ->groupBy('currencyText')
      ->get();
    $spent = $orderTotals->groupBy(fn ($order) => TicaCurrency::normalize($order->currencyText))
      ->map(fn ($orders, $currency) => ['currency' => $currency, 'amount' => round($orders->sum('spent'), 2)])
      ->filter(fn ($total) => $total['amount'] > 0)->values();
    $attended = BookingTicket::query()->whereNotNull('checked_in_at')
      ->where(fn ($query) => $query->where('holder_customer_id', $customer->id)
        ->orWhere(fn ($legacy) => $legacy->whereNull('holder_customer_id')
          ->whereHas('booking', fn ($booking) => $booking->where('customer_id', $customer->id))))
      ->distinct()->count('event_id');

    return [
      'activity' => ['attended' => $attended, 'orders' => $orderTotals->sum('orders'), 'spent' => $spent],
      'events' => array_values($other),
      'saved' => array_values(array_filter(array_map($slugOf, $saved))),
      'receivedTickets' => $received->map(function (BookingTicket $ticket) use ($slugOf) {
        $slug = $slugOf((int) $ticket->event_id);
        if (!$slug) {
          return null;
        }

        return [
          'slug' => $slug,
          'n' => 1,
          'ready' => 1,
          'received' => true,
          'url' => route('customer.booking.ticket.qr', ['id' => $ticket->id]),
        ];
      })->filter()->values()->all(),
      'orders' => $bookings->map(function (Booking $booking) use ($slugOf, $urls) {
        $slug = $slugOf((int) $booking->event_id);
        if (!$slug) {
          return null;
        }
        $total = round((float) $booking->price + (float) $booking->tax, 2);
        $refunded = in_array((string) $booking->refund_status, ['refunded', 'partially_refunded', 'completed'], true) || (float) $booking->refunded_amount > 0;
        $selections = json_decode((string) $booking->variation, true);
        $ticketTypes = collect(is_array($selections) ? $selections : [])
          ->filter(fn ($selection) => is_array($selection) && is_string($selection['name'] ?? null) && filled($selection['name']) && (int) ($selection['qty'] ?? 0) > 0)
          ->map(fn ($selection) => ['label' => $selection['name'], 'quantity' => (int) $selection['qty']])
          ->values()->all();

        return [
          'slug' => $slug,
          'n' => (int) $booking->quantity,
          'ref' => $booking->order_reference,
          'url' => $urls->make((int) $booking->event_id, (int) $booking->id),
          'attended' => (bool) $booking->attended,
          'ready' => $booking->ticket_units_count > 0 ? (int) $booking->ready_ticket_count : ($refunded ? 0 : (int) $booking->quantity),
          'ticketTypes' => $ticketTypes,
          'details' => route('customer.booking_details', ['id' => $booking->id]),
          'id' => (int) $booking->id,
          'placed' => Carbon::parse($booking->created_at)->format('j M Y'),
          'total' => $total,
          'symbol' => \App\Support\TicaCurrency::symbol($booking->currencyText),
          'status' => $refunded ? 'refunded' : ($booking->paymentStatus === 'free' || $total <= 0 ? 'free' : 'paid'),
          'pdf' => route('customer.booking.current-tickets', ['id' => $booking->id]),
          'invoice' => $total > 0 ? route('customer.booking_invoice', ['id' => $booking->id]) : null,
          'resend' => route('customer.booking.resend-tickets', ['id' => $booking->id]),
        ];
      })->filter()->values()->all(),
      'profile' => [
        'fname' => (string) $customer->fname,
        'lname' => (string) $customer->lname,
        'username' => (string) $customer->username,
        'email' => (string) $customer->email,
        'phone' => (string) ($customer->phone ?? ''),
        'city' => (string) ($customer->city ?? ''),
        'country' => (string) ($customer->country ?? ''),
        'photo' => PublicImage::url('assets/admin/img/customer-profile', $customer->photo, $customer->updated_at),
        'social' => !empty($customer->provider),
      ],
      'upgrade' => rescue(fn () => app(\App\Services\OrganizerUpgradeService::class)->headerState($customer), null, false),
      'organizerEmail' => $organizerBooking ? [
        'email' => (string) $organizerBooking->organizer->email,
        'event' => (string) ($organizerBooking->event?->title ?: 'your event'),
        'subject' => 'Question about ' . (string) ($organizerBooking->event?->title ?: 'my event'),
      ] : null,
      'links' => [
        'profile' => route('customer.profile.update'),
        'password' => route('customer.password.update'),
        'data' => route('customer.data-export.index'),
      ],
    ];
  }

  /** A completed order as the design's confirmation page renders it. */
  public function order(Booking $booking): array
  {
    $titles = TicketContent::query()
      ->whereIn('ticket_id', BookingTicket::query()->where('booking_id', $booking->id)->pluck('ticket_id')->filter())
      ->orderBy('language_id')
      ->get()
      ->unique('ticket_id')
      ->pluck('title', 'ticket_id');
    $reference = $booking->order_reference;
    $buyer = trim($booking->fname . ' ' . $booking->lname);
    $total = round((float) $booking->price + (float) $booking->tax, 2);
    $free = $booking->paymentStatus === 'free' || $total <= 0;

    $units = BookingTicket::query()
      ->with('ticket')
      ->where('booking_id', $booking->id)
      ->orderBy('sequence')
      ->get();
    $links = app(BookingCompletionUrlService::class);
    try {
      app(BookingTicketDeliveryService::class)->assertDownloadable($booking);
      $download = $links->tickets($booking);
    } catch (DomainException) {
      $download = null;
    }

    foreach ($units as $unit) {
      if ($unit->status === 'issued' && $unit->holder_customer_id !== null
        && (int) $unit->holder_customer_id !== (int) $booking->customer_id) {
        $unit->setAttribute('status', 'transferred');
      } elseif ($unit->status === 'issued' && $download === null) {
        $unit->setAttribute('status', 'unavailable');
      }
    }

    $documents = app(TicketDocumentService::class);
    $documents->prepareUnits($booking, $units, $download !== null);
    $ticketEvent = $units->isEmpty() ? [] : $documents->eventDetails($booking);

    $tickets = $units
      ->map(function (BookingTicket $ticket) use ($booking, $buyer, $titles, $links, $ticketEvent) {
        return [
          'name' => $ticket->holder_name ?: $buyer,
          'email' => $ticket->holder_email ?: $booking->email,
          'tier' => $ticket->variation_name ?: ($titles[$ticket->ticket_id] ?? __('General admission')),
          'status' => $ticket->status,
          'design' => (array) ($ticket->ticket?->design_settings ?? []),
          'admissionHtml' => view('frontend.event.partials.admission-ticket', [
            'booking' => $booking,
            'ticket' => $ticket,
            'event' => $ticketEvent,
          ])->render(),
          'download' => $ticket->qr_data_uri ? $links->tickets($booking, (int) $ticket->sequence) : null,
        ];
      })
      ->values()
      ->all();

    // Bookings made before ticket units existed still list their admissions.
    if ($tickets === []) {
      $allocations = rescue(fn () => (new TicketIssuanceService())->expectedAllocations($booking), [], false);
      foreach ($allocations as $index => $allocation) {
        $tickets[] = [
          'name' => $buyer,
          'email' => (string) $booking->email,
          'tier' => $allocation['variation_name'] ?: ($titles[$allocation['ticket_id']] ?? TicketContent::query()->where('ticket_id', $allocation['ticket_id'])->value('title') ?? __('General admission')),
          'code' => $reference . '-' . ($index + 1),
          'status' => 'issued',
        ];
      }
    }

    [$join, $reveal] = $this->joinLink($booking);
    $startsAt = $booking->event_date
      ? rescue(fn () => Carbon::parse($booking->event_date), null, false)
      : null;

    return [
      'ref' => $reference,
      'join' => $join,
      'reveal' => $reveal,
      'eventDate' => $startsAt?->format('D, j M'),
      'eventTime' => $startsAt?->format('g:i A'),
      'calendarDate' => $startsAt?->format('Y-m-d'),
      'buyer' => (string) $booking->email,
      'buyerName' => $buyer,
      'total' => $free ? __('Free') : $this->money($booking, $total),
      'free' => $free,
      'guest' => empty($booking->customer_id),
      'known' => false,
      'pending' => in_array((string) $booking->paymentStatus, ['pending', 'processing'], true),
      'download' => $tickets !== [] ? $download : null,
      'tickets' => $tickets,
    ];
  }

  /**
   * The online join link, shown on the ticket from the organiser's chosen
   * time before the start (or straight away) until the event ends.
   *
   * @return array{0: ?string, 1: int}
   */
  private function joinLink(Booking $booking): array
  {
    $event = Event::query()->find($booking->event_id);
    if (!$event || !($event->event_type === 'online' || $event->is_hybrid) || empty($event->online_join_url)) {
      return [null, 15];
    }
    $reveal = (int) ($event->join_reveal_minutes ?? 15);
    $start = rescue(fn () => Carbon::parse($booking->event_date ?: trim($event->start_date . ' ' . $event->start_time)), null, false);
    $opens = $reveal === 0 || !$start ? now() : $start->copy()->subMinutes($reveal);
    $open = now()->greaterThanOrEqualTo($opens) && now()->lessThan(Carbon::parse($event->end_date_time));

    return [$open ? (string) $event->online_join_url : null, $reveal];
  }

  private function money(Booking $booking, float $amount): string
  {
    $symbol = (string) ($booking->currencySymbol ?: '₦');
    $value = preg_replace('/\.00$/', '', number_format($amount, 2));

    return $booking->currencySymbolPosition === 'right' ? $value . $symbol : $symbol . $value;
  }

  /** Gate staff (scanner accounts) see only check-in, for their organiser's events. */
  private function gate(Language $language): ?array
  {
    $staff = Auth::guard('scanner')->user();
    if (!$staff || $staff->status !== 'active' || (int) Session::get('scanner_auth_version', -1) !== (int) $staff->auth_version) {
      return null;
    }
    $events = (new EventCatalog($language))->forOrganizer((int) $staff->organizer_id)
      ->filter(fn ($event) => $event['status'] === 1 && $event['endTs'] > now()->subDays(2)->getTimestampMs())
      ->sortBy('ts')
      ->map(fn ($event) => ['id' => $event['id'], 'label' => $event['name'] . ', ' . date('D', intdiv($event['ts'], 1000)) . ' ' . $event['day'] . ' ' . $event['mon']])
      ->values()
      ->all();

    return ['name' => (string) $staff->name, 'events' => $events];
  }

  private function customer(): ?array
  {
    $customer = Auth::guard('customer')->user();
    if (!$customer) {
      return null;
    }

    return [
      'id' => (int) $customer->id,
      'name' => trim($customer->fname . ' ' . $customer->lname) ?: $customer->username,
      'email' => (string) $customer->email,
      'phone' => (string) ($customer->phone ?? ''),
      'photo' => PublicImage::url('assets/admin/img/customer-profile', $customer->photo, $customer->updated_at),
    ];
  }

  private function organizer(Language $language): ?array
  {
    $organizer = Auth::guard('organizer')->user();
    if (!$organizer) {
      return null;
    }
    $name = OrganizerInfo::query()->where('organizer_id', $organizer->id)->where('language_id', $language->id)->value('name');

    $account = OrganizerPayoutAccount::query()
      ->where('organizer_id', $organizer->id)
      ->orderByDesc('is_default')
      ->latest('id')
      ->first();

    return [
      'id' => (int) $organizer->id,
      'name' => $name ?: (string) $organizer->username,
      'email' => (string) $organizer->email,
      'kyc' => (string) ($organizer->kyc_status ?? ''),
      'payout' => $account ? [
        'name' => (string) $account->resolved_account_name,
        'bank' => (string) $account->bank_name,
        'num' => (string) $account->account_last4,
        'verified' => $account->verified_at !== null && $account->status === 'verified',
      ] : null,
    ];
  }

  private function routes(): array
  {
    return [
      'checkout' => route('check-out2'),
      'waitlist' => url('event/{id}/waitlist'),
      'wishlistAdd' => url('addto/wishlist/{id}'),
      'contact' => route('contact.send_mail'),
      'subscribe' => route('store_subscriber'),
    ];
  }
}
