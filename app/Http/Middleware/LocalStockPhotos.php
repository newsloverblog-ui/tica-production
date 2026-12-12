<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serve the site's stock photos from our own server.
 *
 * Several pages (and admin settings such as the home hero) point at
 * images.unsplash.com. Some Nigerian networks cannot reach that host, so
 * those visitors saw blank heroes. When a local copy exists in
 * public/assets/tica-ui/img/photos/{id}-l.jpg (1800px) or -s.jpg (900px),
 * the Unsplash address in the outgoing HTML/JSON is swapped for it.
 */
class LocalStockPhotos
{
  private const DIR = 'assets/tica-ui/img/photos';

  /** Matches plain and JSON-escaped Unsplash photo URLs with their query string. */
  private const PATTERN = '~https?:(?:\\\\/|/){2}images\.unsplash\.com(?:\\\\/|/)photo-([A-Za-z0-9-]+)((?:\?(?:[A-Za-z0-9=._%,+-]|&amp;|&|\\\\u0026)*)?)~';

  public function handle(Request $request, Closure $next): Response
  {
    $response = $next($request);

    $type = (string) $response->headers->get('Content-Type', '');
    if (
      $response instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse
      || $response instanceof \Symfony\Component\HttpFoundation\StreamedResponse
      || ($type !== '' && !str_contains($type, 'html') && !str_contains($type, 'json'))
    ) {
      return $response;
    }

    $content = $response->getContent();
    if (!is_string($content) || !str_contains($content, 'images.unsplash.com')) {
      return $response;
    }

    $response->setContent(self::rewrite($content));

    return $response;
  }

  public static function rewrite(string $content): string
  {
    return (string) preg_replace_callback(self::PATTERN, function (array $m): string {
      $id = $m[1];
      $query = str_replace(['&amp;', '\\u0026'], '&', $m[2] ?? '');
      $width = preg_match('/(?:^|[?&])w=(\d+)/', $query, $w) ? (int) $w[1] : 1800;
      $size = $width <= 900 ? 's' : 'l';

      foreach ([$size, $size === 's' ? 'l' : 's'] as $candidate) {
        $file = self::DIR . '/' . $id . '-' . $candidate . '.jpg';
        if (is_file(public_path($file))) {
          return asset($file);
        }
      }

      return $m[0];
    }, $content);
  }
}
