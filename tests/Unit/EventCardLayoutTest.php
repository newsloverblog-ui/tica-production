<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Event cards (Discover, home, More events) give "Buy tickets" its own
 * full-width row so the price, countdown and button never squeeze or cut
 * off, and a real flyer photo isn't covered by the name and date again.
 */
class EventCardLayoutTest extends TestCase
{
    public function test_card_layout_rules(): void
    {
        $css = file_get_contents(dirname(__DIR__, 2) . '/public/assets/tica-ui/css/tica.css');
        $block = substr($css, strrpos($css, '/* ===== Event cards'));
        $this->assertStringContainsString('grid-template-areas:"meta save" "get get"', $block);
        $this->assertStringContainsString('.grid4 .card .buy .get{grid-area:get;width:100%', $block);
        $this->assertStringContainsString('.grid4 .card .flyer .p.pp strong,.grid4 .card .flyer .p.pp small{display:none}', $block);
        $this->assertStringContainsString('@media (max-width:600px)', $block);
        $this->assertStringContainsString('.grid4 .card .cardlink .flyer{height:100%;min-height:136px', $block);
    }
}
