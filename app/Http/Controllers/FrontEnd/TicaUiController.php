<?php

namespace App\Http\Controllers\FrontEnd;

use App\Http\Controllers\Controller;
use App\Models\BasicSettings\SEO;
use App\Models\Event;
use App\Models\Event\Booking;
use App\Models\Organizer;
use App\Models\OrganizerInfo;
use App\Models\TicaTrackingLink;
use App\Models\TicaTrackingPixel;
use App\Models\TicaPromotionCampaign;
use App\Services\TicaUi\EventCatalog;
use App\Services\TicaUi\TicaUiPayload;
use App\Services\TicaPromotionAnalyticsService;
use App\Services\TicaPromotionPlacementService;
use App\Support\PublicImage;
use App\Support\TicaSite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Serves the TICA design shell. Every public page of the design lives in one
 * document; the server picks the first page and supplies live data, and the
 * design's own router takes over navigation from there.
 */
class TicaUiController extends Controller
{
  private const TITLES = [
    'home' => 'Home', 'discover' => 'Discover events', 'how' => 'How TICA works', 'pricing' => 'Pricing',
    'about' => 'About us', 'contact' => 'Contact', 'create' => 'Create an event', 'policies' => 'Terms and policies',
    'login' => 'Log in', 'account' => 'Your tickets', 'checkin' => 'Gate check-in', 'tickets' => 'My tickets',
    'dashboard' => 'Dashboard', 'signup' => 'Create your account', 'forgot' => 'Reset your password', 'join' => 'Join',
    'missing' => 'Page not found', 'content' => 'TICA',
  ];

  private const PUBLIC_DESCRIPTIONS = [
    'discover' => 'Find upcoming concerts, campus nights and conferences on TICA. Browse events by city, date, category or ticket price.',
    'how' => 'See how TICA works for event organisers and ticket buyers, from setting ticket prices to scanning e-tickets at the gate.',
    'pricing' => 'See the booking fee for paid tickets and estimate what buyers pay and organisers receive with the TICA fee calculator.',
    'contact' => 'Contact TICA for help finding your tickets, getting started as an organiser or running a larger event.',
  ];

  private const SEO_PAGES = [
    'home' => 'home', 'discover' => 'event', 'about' => 'about', 'contact' => 'contact',
    'how' => 'faq', 'login' => 'customer_login', 'signup' => 'customer_signup',
    'forgot' => 'customer_forget_password', 'join' => 'organizer',
  ];

  public function page(Request $request, TicaUiPayload $payload, string $page = 'home', ?string $section = null)
  {
    // Laravel hands route values over by position, so /dashboard/{section} with a
    // 'page' default arrives swapped. Read both by name instead.
    $page = (string) ($request->route('page') ?? 'home');
    $section = $request->route('section');
    if ($page === 'tickets' && $request->user('customer')) {
      return redirect(route('tica.account') . '#tickets');
    }
    $path = $page === 'home' ? '' : $page . ($section ? '/' . $section : '');

    $response = $this->render($request, $payload, $page, $path);
    if ($page === 'account') {
      $response->header('Cache-Control', 'private, no-store');
    }

    return $response;
  }

  /** Admins create in the same ticketing and seating builder as organisers. */
  public function adminCreate(Request $request, TicaUiPayload $payload)
  {
    return $this->render($request, $payload, 'create', 'create', 200, null, [
      'adminBuilder' => $this->adminBuilder(),
    ]);
  }

  /** Admins edit an event in the same builder, filled in with the saved event. */
  public function adminEdit(Request $request, TicaUiPayload $payload, int $id)
  {
    $event = Event::query()->findOrFail($id);
    $language = $this->getLanguage();

    return $this->render($request, $payload, 'create', 'create', 200, null, [
      'adminBuilder' => $this->adminBuilder(),
      'builderEdit' => [
        'event' => (new \App\Services\TicaUi\EventBuilderPrefill())->build($event, (int) $language->id),
        'endpoint' => route('admin.event_builder.update', ['id' => $event->id]),
        'deleteUrl' => route('admin.event_management.delete_event', ['id' => $event->id]),
        'ticketsUrl' => route('admin.event.ticket', ['language' => $language->code, 'event_id' => $event->id, 'event_type' => $event->event_type]),
      ],
    ]);
  }

  /** Organisers edit their own event in the builder they created it with. */
  public function organizerEdit(Request $request, TicaUiPayload $payload, int $id)
  {
    $organizer = \Illuminate\Support\Facades\Auth::guard('organizer')->user();
    $event = Event::query()->whereKey($id)->where('organizer_id', $organizer->id)->firstOrFail();
    if ($event->isArchived()) {
      return redirect('/dashboard/events')->with('error', 'Restore this event from Archived before editing it.');
    }

    return $this->render($request, $payload, 'create', 'create/' . $event->id, 200, null, [
      'builderEdit' => [
        'event' => (new \App\Services\TicaUi\EventBuilderPrefill())->build($event, (int) $this->getLanguage()->id),
        'endpoint' => url('/tica-api/organizer/events/' . $event->id . '/details'),
        'backUrl' => url('/dashboard/events'),
      ],
    ]);
  }

  private function adminBuilder(): array
  {
    $language = $this->getLanguage();
    $names = OrganizerInfo::query()
      ->where('language_id', $language->id)
      ->pluck('name', 'organizer_id');
    $organizers = Organizer::query()
      ->where('status', 1)
      ->orderBy('username')
      ->get(['id', 'username', 'email'])
      ->map(fn (Organizer $organizer) => [
        'id' => (int) $organizer->id,
        'name' => (string) ($names[$organizer->id] ?? $organizer->username ?? $organizer->email),
        'email' => (string) $organizer->email,
      ])->values()->all();

    return [
      'endpoint' => route('admin.event_builder.store'),
      'backUrl' => route('admin.event_management.event', ['language' => $language->code]),
      'settingsUrl' => route('admin.event_management.event', ['language' => $language->code]),
      'organizers' => $organizers,
      'adminName' => trim((string) auth('admin')->user()?->first_name . ' ' . (string) auth('admin')->user()?->last_name) ?: 'TICA admin',
    ];
  }

  public function event(Request $request, TicaUiPayload $payload, string $slug, int $id)
  {
    $event = (new EventCatalog($this->getLanguage()))->find($id);
    if (!$event) {
      return $this->missing($request, $payload);
    }

    return redirect()->to($event['url'] . ($request->getQueryString() ? '?' . $request->getQueryString() : ''), 301);
  }

  /** "Contact the organiser": opens the visitor's email app addressed to the event's organiser. */
  public function contactOrganizer(int $event)
  {
    $found = (new EventCatalog($this->getLanguage()))->find($event);
    $email = $found['organizerEmail'] ?? null;
    if (!$email) {
      return redirect('/contact');
    }

    return redirect()->away('mailto:' . $email . '?subject=' . rawurlencode('Question about ' . $found['name']));
  }

  public function publicEvent(Request $request, TicaUiPayload $payload, string $category, string $eventSlug)
  {
    $event = (new EventCatalog($this->getLanguage()))->findByPublicPath($category, $eventSlug);
    if (!$event) {
      return $this->missing($request, $payload);
    }

    $this->recordTrackingClick($request, $event['id']);

    return $this->render($request, $payload, 'event', ltrim($event['publicPath'], '/'), 200, $event);
  }

  public function checkout(Request $request, TicaUiPayload $payload, string $slug, int $id)
  {
    return $this->eventPage($request, $payload, 'checkout', $slug, $id);
  }

  /** The order confirmation, reached from the signed booking-complete link. */
  public function order(Request $request, TicaUiPayload $payload, Booking $booking)
  {
    $catalog = new EventCatalog($this->getLanguage());
    $event = $catalog->find((int) $booking->event_id) ?? $catalog->find((int) $booking->event_id, true);
    abort_unless($event, 404);

    return $this->render($request, $payload, 'ticket', 'ticket/' . $event['slug'], 200, $event, ['order' => $payload->order($booking)])
      ->header('Cache-Control', 'no-store, private')
      ->header('Pragma', 'no-cache');
  }

  /** A team invite opens the design's sign-up page, set up to accept it. */
  public function teamAccept(Request $request, TicaUiPayload $payload, string $token)
  {
    $member = app(\App\Services\TicaUi\OrganizerTeam::class)->invitation($token);
    $orgName = $member ? (\App\Models\OrganizerInfo::query()->where('organizer_id', $member->organizer_id)->value('name') ?: 'an organiser') : null;
    $roles = ['gate' => 'Gate staff', 'manager' => 'Manager', 'finance' => 'Finance'];

    return $this->render($request, $payload, 'signup', 'signup', $member ? 200 : 410, null, [
      'teamInvite' => $member
        ? ['token' => $token, 'email' => $member->email, 'org' => $orgName, 'role' => $roles[$member->role] ?? $member->role]
        : ['expired' => true],
    ]);
  }

  public function missing(Request $request, TicaUiPayload $payload)
  {
    return $this->render($request, $payload, 'missing', ltrim($request->path(), '/'), 404);
  }

  /** The blog, in the TICA design. ?category=slug narrows it to one category. */
  public function blog(Request $request, TicaUiPayload $payload)
  {
    $language = $this->getLanguage();
    $categories = DB::table('blog_categories')->where('language_id', $language->id)->where('status', 1)->orderBy('serial_number')->get(['name', 'slug']);
    $category = $categories->firstWhere('slug', (string) $request->query('category'));
    $posts = DB::table('blogs')
      ->join('blog_informations', 'blogs.id', '=', 'blog_informations.blog_id')
      ->leftJoin('blog_categories', 'blog_categories.id', '=', 'blog_informations.blog_category_id')
      ->where('blog_informations.language_id', $language->id)
      ->when($category, fn ($query) => $query->where('blog_categories.slug', $category->slug))
      ->orderBy('blogs.serial_number')
      ->get(['blogs.image', 'blogs.created_at', 'blog_informations.title', 'blog_informations.slug', 'blog_informations.content', 'blog_categories.name as category']);
    $seo = $language->seoInfo()->first();

    return $this->renderContent($request, $payload, 'blog', [
      'kind' => 'blog',
      'title' => 'Blog',
      'lead' => 'Stories, tips and news from the TICA community.',
      'posts' => $posts,
      'categories' => $categories,
      'category' => $category,
    ], $seo?->descriptionFor('blog') ?? 'Stories, tips and news from TICA.', keywords: $seo?->meta_keyword_blog);
  }

  public function blogPost(Request $request, TicaUiPayload $payload, string $slug)
  {
    $language = $this->getLanguage();
    $post = DB::table('blogs')
      ->join('blog_informations', 'blogs.id', '=', 'blog_informations.blog_id')
      ->leftJoin('blog_categories', 'blog_categories.id', '=', 'blog_informations.blog_category_id')
      ->where('blog_informations.language_id', $language->id)
      ->where('blog_informations.slug', $slug)
      ->first(['blogs.id', 'blogs.image', 'blogs.created_at', 'blog_informations.title', 'blog_informations.author', 'blog_informations.content', 'blog_informations.meta_description', 'blog_categories.name as category', 'blog_categories.slug as category_slug']);
    if (!$post) {
      return $this->missing($request, $payload);
    }
    $related = DB::table('blogs')
      ->join('blog_informations', 'blogs.id', '=', 'blog_informations.blog_id')
      ->where('blog_informations.language_id', $language->id)
      ->where('blogs.id', '!=', $post->id)
      ->orderBy('blogs.serial_number')->limit(3)
      ->get(['blogs.image', 'blogs.created_at', 'blog_informations.title', 'blog_informations.slug', 'blog_informations.content']);

    return $this->renderContent($request, $payload, 'blog/' . $slug, [
      'kind' => 'post',
      'title' => $post->title,
      'post' => $post,
      'related' => $related,
    ], $post->meta_description ?: Str::limit(trim(strip_tags($post->content)), 158), PublicImage::url('assets/admin/img/blogs', $post->image));
  }

  /** A page made under Website > Pages, at /its-slug. */
  public function customPage(Request $request, TicaUiPayload $payload, string $slug)
  {
    $page = DB::table('pages')
      ->join('page_contents', 'pages.id', '=', 'page_contents.page_id')
      ->where('pages.status', 1)
      ->where('page_contents.language_id', $this->getLanguage()->id)
      ->where('page_contents.slug', $slug)
      ->first(['page_contents.title', 'page_contents.content', 'page_contents.meta_description', 'page_contents.updated_at']);
    if (!$page) {
      return $this->missing($request, $payload);
    }

    return $this->renderContent($request, $payload, $slug, [
      'kind' => 'page',
      'title' => $page->title,
      'page' => $page,
    ], $page->meta_description ?: Str::limit(trim(strip_tags((string) $page->content)), 158));
  }

  /** Blog, posts and pages share one server-rendered page in the design shell. */
  private function renderContent(Request $request, TicaUiPayload $payload, string $path, array $content, string $description, ?string $image = null, ?string $keywords = null)
  {
    return $this->render($request, $payload, 'content', $path, 200, null, ['content' => ['title' => $content['title']]], [
      'content' => $content,
      'meta' => ['title' => $content['title'] . ' | TICA', 'description' => $description, 'ogTitle' => $content['title'] . ' | TICA', 'ogDescription' => $description, 'image' => $image, 'keywords' => trim(strip_tags((string) $keywords))],
    ]);
  }

  private function eventPage(Request $request, TicaUiPayload $payload, string $page, string $slug, int $id)
  {
    $event = (new EventCatalog($this->getLanguage()))->find($id, forCheckout: $page === 'checkout');
    if (!$event) {
      return $this->render($request, $payload, 'missing', $page . '/' . $slug . '/' . $id, 404);
    }

    [$eventSlug] = explode('/', $event['slug']);
    if (urldecode($slug) !== $eventSlug) {
      return redirect('/' . $page . '/' . $event['slug'], 301);
    }

    return $this->render($request, $payload, $page, $page . '/' . $event['slug'], 200, $event);
  }

  private function render(Request $request, TicaUiPayload $payload, string $page, string $path, int $status = 200, ?array $event = null, array $extra = [], array $view = [])
  {
    $language = $this->getLanguage();
    if ($event && !empty($event['organizerId']) && Schema::hasTable('tica_tracking_pixels')) {
      $extra['trackingProviders'] = TicaTrackingPixel::query()
        ->where('organizer_id', (int) $event['organizerId'])
        ->where('status', 'approved')
        ->get(['provider', 'pixel_identifier'])
        ->map(fn (TicaTrackingPixel $pixel) => ['provider' => $pixel->provider, 'id' => $pixel->pixel_identifier])
        ->values()->all();
    }
    if (in_array($page, ['home', 'discover', 'how', 'pricing', 'about', 'contact'], true) && Schema::hasTable('tica_promotion_campaigns')) {
      $popup = app(TicaPromotionPlacementService::class)->rotating('event_popup');
      if ($popup) {
        app(TicaPromotionAnalyticsService::class)->recordVisit($popup, 'impression', $request);
        $content = optional($popup->event)->information;
        $extra['promotionPopup'] = [
          'id' => (int) $popup->id,
          'headline' => (string) ($popup->headline ?: optional($content)->title ?: __('Featured event')),
          'body' => (string) ($popup->body ?: __('Discover this event on TICA.')),
          'image' => PublicImage::url('assets/admin/img/tica-promotions', $popup->creative_path),
          'url' => route('tica.promotion.click', $popup->id),
        ];
      }
    }
    $data = $payload->build($language, $path, $event, $extra);
    $siteSeo = TicaSite::get('seo');
    $pages = $page === 'checkout' ? [] : $this->pageMetadata($siteSeo, $language->id);
    $pageTitle = $event ? $event['name'] . ' | TICA' : ($pages[$page]['title'] ?? 'TICA');
    $description = $event
      ? Str::limit(trim(strip_tags($event['desc'])) ?: $event['name'] . ', ' . $event['label'], 158)
      : ($pages[$page]['description'] ?? $siteSeo['description']);
    $shareImage = $siteSeo['og_image'] ?: (TicaSite::get('home')['hero_images'][0] ?? '');
    $meta = $view['meta'] ?? [];
    $image = ($meta['image'] ?? $event['image'] ?? null) ?: (filled($shareImage) ? TicaSite::imageUrl($shareImage) : null);
    $meta['image'] = $image ? url($image) : null;
    $meta += [
      'title' => $pageTitle,
      'description' => $description,
      'keywords' => $event ? '' : ($pages[$page]['keywords'] ?? ''),
      'ogTitle' => $pageTitle,
      'ogDescription' => $description,
      'robots' => in_array($page, ['checkout', 'login', 'signup', 'forgot', 'account', 'tickets', 'dashboard', 'create', 'checkin', 'missing'], true) ? 'noindex,follow' : (($siteSeo['index_site'] ?? true) ? 'index,follow' : 'noindex,follow'),
    ];
    $data['pageMetadata'] = $pages;
    $data['initialMetadata'] = ['page' => $page] + array_intersect_key($meta, array_flip(['title', 'description', 'keywords', 'ogTitle', 'ogDescription']));
    $structuredData = $event ? $this->eventSchema($event) : null;
    if ($page === 'about') {
      $brand = TicaSite::get('branding');
      $structuredData = [
        '@context' => 'https://schema.org',
        '@type' => 'AboutPage',
        'url' => url('/about'),
        'name' => $pageTitle,
        'mainEntity' => [
          '@type' => 'Organization',
          'name' => $brand['site_name'],
          'url' => url('/'),
          'logo' => url(TicaSite::imageUrl($brand['logo'])),
        ],
      ];
    }

    return response()->view('tica-ui.app', [
      'initialPage' => $page,
      'payload' => $data,
      'assetVersion' => $this->assetVersion(),
      'meta' => $meta,
      'structuredData' => $structuredData,
      'content' => $view['content'] ?? null,
    ], $status);
  }

  private function pageMetadata(array $siteSeo, int $languageId): array
  {
    $seo = SEO::where('language_id', $languageId)->first();
    $pages = [];
    foreach (self::TITLES as $page => $title) {
      $field = self::SEO_PAGES[$page] ?? null;
      $description = $field ? $seo?->descriptionFor($field) : null;
      $pages[$page] = [
        'title' => $page === 'home' ? $siteSeo['title'] : $title . ' | TICA',
        'description' => $description ?? self::PUBLIC_DESCRIPTIONS[$page] ?? $siteSeo['description'],
        'keywords' => $field ? trim(strip_tags((string) $seo?->getAttribute('meta_keyword_' . $field))) : '',
      ];
    }

    return $pages;
  }

  /** Count one click per visitor session for an organiser's tracking link (?ref=CODE). */
  private function recordTrackingClick(Request $request, int $eventId): void
  {
    $code = strtoupper(trim((string) $request->query('ref', '')));
    if ($code === '' || !preg_match('/^[A-Z0-9]{4,32}$/', $code)) {
      return;
    }
    $link = TicaTrackingLink::query()
      ->where('code', $code)
      ->where('is_active', true)
      ->where(fn ($query) => $query->whereNull('event_id')->orWhere('event_id', $eventId))
      ->first();
    if (!$link || (int) Event::query()->whereKey($eventId)->value('organizer_id') !== (int) $link->organizer_id) {
      return;
    }
    $seen = (array) $request->session()->get('tica_tracking_clicks', []);
    if (!in_array($link->id, $seen, true)) {
      $link->increment('clicks');
      $link->forceFill(['last_clicked_at' => now()])->save();
      $request->session()->put('tica_tracking_clicks', array_slice(array_merge($seen, [$link->id]), -50));
    }
    $request->session()->put('tica_tracking_link_id', $link->id);
  }

  private function eventSchema(array $event): array
  {
    return array_filter([
      '@context' => 'https://schema.org',
      '@type' => 'Event',
      'name' => $event['name'],
      'startDate' => date(DATE_ATOM, intdiv($event['ts'], 1000)),
      'eventAttendanceMode' => $event['mode'] === 'online' ? 'https://schema.org/OnlineEventAttendanceMode' : 'https://schema.org/OfflineEventAttendanceMode',
      'location' => $event['mode'] === 'online'
        ? ['@type' => 'VirtualLocation', 'url' => $event['url']]
        : ['@type' => 'Place', 'name' => $event['venue'], 'address' => trim($event['venue'] . ', ' . $event['city'] . ', ' . $event['country'], ', ')],
      'image' => $event['image'],
      'description' => Str::limit(trim(strip_tags($event['desc'])), 300),
      'organizer' => ['@type' => 'Organization', 'name' => $event['by']],
      'url' => $event['url'],
    ]);
  }

  private function assetVersion(): string
  {
    return tica_asset_version('assets/tica-ui');
  }
}
