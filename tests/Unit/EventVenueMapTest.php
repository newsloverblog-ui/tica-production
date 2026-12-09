<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** The event page shows a real, zoomable map of the venue with links to get directions. */
class EventVenueMapTest extends TestCase
{
    public function test_venue_section_embeds_a_real_map_with_directions(): void
    {
        $root = dirname(__DIR__, 2);
        $js = file_get_contents($root . '/public/assets/tica-ui/js/tica.js');
        $this->assertStringContainsString("window.venueMap=function(e,query){", $js);
        $this->assertStringContainsString('https://maps.google.com/maps?q=', $js);
        $this->assertStringContainsString('&output=embed', $js);
        $this->assertStringContainsString('https://www.google.com/maps/dir/?api=1&destination=', $js);
        $this->assertStringContainsString("'+window.venueMap(e,venueQuery)+'", $js);
        $this->assertStringNotContainsString('<a class="map" target="_blank"', $js);

        // The site's security policy must keep allowing the map frame.
        $this->assertStringContainsString("frame-src 'self' https:", file_get_contents($root . '/config/security.php'));
        $this->assertStringContainsString('.ev-map iframe{', file_get_contents($root . '/public/assets/tica-ui/css/tica.css'));
    }
}
