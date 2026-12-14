<?php

namespace App\Http\Controllers\FrontEnd;

use App\Http\Controllers\Controller;
use App\Models\CustomPage\PageContent;
use App\Models\Event;
use App\Models\Organizer;
use App\Models\Language;
use App\Services\TicaUi\EventCatalog;
use App\Support\TicaSite;
use Carbon\Carbon;

class TicaSeoController extends Controller
{
    public function sitemap()
    {
        $language = Language::query()->where('is_default', 1)->firstOrFail();
        // The blog is left out while it only holds placeholder posts; add '/blog' back once real posts exist.
        $urls = collect(['/', '/discover', '/how', '/pricing', '/about', '/contact', '/organizers'])
            ->map(fn (string $path) => ['loc' => url($path), 'lastmod' => null]);

        PageContent::query()->join('pages', 'pages.id', '=', 'page_contents.page_id')
            ->where('pages.status', 1)->where('page_contents.language_id', $language->id)
            ->get(['page_contents.slug', 'page_contents.updated_at'])
            ->each(fn ($page) => $urls->push(['loc' => url('/' . $page->slug), 'lastmod' => $page->updated_at ? Carbon::parse($page->updated_at)->toAtomString() : null]));

        $events = (new EventCatalog($language))->upcoming(500);
        $eventUpdated = Event::query()->whereIn('id', $events->pluck('id'))->pluck('updated_at', 'id');
        $events->each(fn (array $event) => $urls->push([
            'loc' => $event['url'],
            'lastmod' => !empty($eventUpdated[$event['id']]) ? Carbon::parse($eventUpdated[$event['id']])->toAtomString() : null,
        ]));

        // Public profiles of active organisers who have at least one published event.
        Organizer::query()->where('status', 1)
            ->whereIn('id', Event::query()->where('status', 1)->select('organizer_id'))
            ->get(['id', 'username', 'updated_at'])
            ->each(fn (Organizer $organizer) => $urls->push([
                'loc' => route('frontend.organizer.details', array_values(array_filter([$organizer->id, str_replace(' ', '-', (string) $organizer->username)], fn ($part) => $part !== ''))),
                'lastmod' => $organizer->updated_at ? Carbon::parse($organizer->updated_at)->toAtomString() : null,
            ]));

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($urls->unique('loc') as $entry) {
            $xml .= '<url><loc>' . htmlspecialchars($entry['loc'], ENT_XML1) . '</loc>';
            if ($entry['lastmod']) $xml .= '<lastmod>' . htmlspecialchars($entry['lastmod'], ENT_XML1) . '</lastmod>';
            $xml .= '</url>';
        }
        $xml .= '</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=900']);
    }

    public function robots()
    {
        $index = (bool) (TicaSite::get('seo')['index_site'] ?? true);
        $lines = $index
            ? [
                'User-agent: *',
                'Allow: /',
                // Private, personal or form-only pages: nothing here should appear in search results.
                'Disallow: /admin',
                'Disallow: /dashboard',
                'Disallow: /account',
                'Disallow: /checkout',
                'Disallow: /order',
                'Disallow: /tickets',
                'Disallow: /ticket/',
                'Disallow: /ticket-claim/',
                'Disallow: /ticket-transfer/',
                'Disallow: /create',
                'Disallow: /checkin',
                'Disallow: /login',
                'Disallow: /signup',
                'Disallow: /forgot',
                'Disallow: /join',
                'Disallow: /customer/',
                'Disallow: /tica-api/',
                'Disallow: /event-contact/',
                // Organiser dashboards are private; their public profile pages stay crawlable.
                'Disallow: /organizer/',
                'Allow: /organizer/details/',
                '',
                'Sitemap: ' . url('/sitemap.xml'),
            ]
            : ['User-agent: *', 'Disallow: /'];

        return response(implode("\n", $lines) . "\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=900']);
    }
}
