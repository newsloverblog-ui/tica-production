<?php

namespace Tests\Unit;

use App\Http\Middleware\LocalStockPhotos;
use Tests\TestCase;

class LocalStockPhotosTest extends TestCase
{
  public function test_known_photos_are_served_locally_at_the_right_size(): void
  {
    $big = 'https://images.unsplash.com/photo-1647796310365-8741019c7ca9?auto=format&amp;fit=crop&amp;w=1800&amp;q=72';
    $small = 'https://images.unsplash.com/photo-1711743658461-38c875d37c8e?auto=format&fit=crop&w=800&q=70';

    $out = LocalStockPhotos::rewrite('<img src="' . $big . '"><img data-src="' . $small . '">');

    $this->assertStringNotContainsString('unsplash', $out);
    $this->assertStringContainsString('assets/tica-ui/img/photos/1647796310365-8741019c7ca9-l.jpg"', $out);
    $this->assertStringContainsString('assets/tica-ui/img/photos/1711743658461-38c875d37c8e-s.jpg"', $out);
  }

  public function test_json_escaped_urls_are_rewritten_without_breaking_the_json(): void
  {
    $json = json_encode(['art' => '<img data-src="https://images.unsplash.com/photo-1690013429722-87852aae164b?auto=format&fit=crop&w=900&q=72">'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT);

    $out = LocalStockPhotos::rewrite($json);

    $this->assertStringNotContainsString('unsplash', $out);
    $decoded = json_decode($out, true);
    $this->assertIsArray($decoded);
    $this->assertStringContainsString('photos/1690013429722-87852aae164b-s.jpg"', $decoded['art']);
  }

  public function test_unknown_photos_are_left_alone(): void
  {
    $url = 'https://images.unsplash.com/photo-0000000000000-unknown?w=900';

    $this->assertSame('<img src="' . $url . '">', LocalStockPhotos::rewrite('<img src="' . $url . '">'));
  }
}
