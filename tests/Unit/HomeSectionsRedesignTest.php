<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Homepage sections redesigned in Dec 2026: featured event, categories, popular events, buyers, organisers. */
class HomeSectionsRedesignTest extends TestCase
{
    private function file(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $path);
    }

    public function test_markup_has_the_new_sections(): void
    {
        $home = $this->file('resources/views/tica-ui/pages/home.blade.php');
        foreach (['spot spot--v2', 'id="spot-tag"', 'id="spot-from"', 'class="spot-side"', 'All categories', 'What people across Nigeria are getting tickets for',
            'Browse all events', 'data-tab="weekend"', 'class="hgrid" id="home-wall"', 'For organisers', 'For ticket buyers'] as $needle) {
            $this->assertStringContainsString($needle, $home);
        }
    }

    public function test_script_builds_the_new_cards_and_filters(): void
    {
        $js = $this->file('public/assets/tica-ui/js/tica.js');
        $this->assertStringContainsString('function homeCard(e){', $js);
        $this->assertStringContainsString("list.map(homeCard)", $js);
        $this->assertStringContainsString('function weekendRange(){', $js);
        $this->assertStringContainsString("<small>Explore events</small>", $js);
        $this->assertStringContainsString("\$('spot-from').textContent=", $js);
    }

    public function test_styles_cover_phone_and_tablet(): void
    {
        $css = $this->file('public/assets/tica-ui/css/tica.css');
        $block = substr($css, strrpos($css, '/* ===== Homepage sections, Dec 2026 redesign'));
        $this->assertStringContainsString('.hgrid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr))', $block);
        $this->assertStringContainsString('@media (max-width:600px)', $block);
        $this->assertStringContainsString('@media (max-width:1100px)', $block);
        $this->assertStringContainsString('prefers-reduced-motion', $block);
    }
}
