<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Poster event cards use TICA navy, a bolder title, and a fallback for missing flyers. */
class BrandPosterCardTest extends TestCase
{
    public function test_poster_cards_use_brand_colours_and_fallback(): void
    {
        $root = dirname(__DIR__, 2);
        $css = file_get_contents($root . '/public/assets/tica-ui/css/tica.css');
        $block = substr($css, strrpos($css, '/* ===== Event poster cards in TICA colours'));
        $this->assertStringContainsString('.card{background:#0B2447!important', $block);
        $this->assertStringContainsString('font-weight:800!important', $block);
        $this->assertStringContainsString('.cdate{margin:0 0 6px!important;color:#F2A06B!important', $block);
        $this->assertStringContainsString('.get{display:inline-flex!important', $block);
        $this->assertStringContainsString('.p.noimg>em', $block);

        $js = file_get_contents($root . '/public/assets/tica-ui/js/tica.js');
        $this->assertStringContainsString("box.classList.add('noimg')", $js);
    }
}
