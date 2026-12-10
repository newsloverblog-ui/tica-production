<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Event cards (home, More events, saved) are all the same height with a
 * border: photo with the event's name and date, the heart on the photo,
 * and the price beside a "Buy tickets" button pinned to the bottom.
 */
class EventCardLayoutTest extends TestCase
{
    public function test_card_layout_rules(): void
    {
        $root = dirname(__DIR__, 2);
        $css = file_get_contents($root . '/public/assets/tica-ui/css/tica.css');
        $block = substr($css, strrpos($css, '/* ===== Event cards'));
        $this->assertStringContainsString('.grid4 .card{position:relative;display:flex!important;flex-direction:column;height:100%', $block);
        $this->assertStringContainsString('border:1px solid #D5DCE8!important', $block);
        $this->assertStringContainsString('aspect-ratio:5/4!important', $block);
        $this->assertStringContainsString('margin-top:auto!important', $block);
        $this->assertStringContainsString('@media (max-width:600px)', $block);
        $this->assertStringNotContainsString('.grid4 .card .flyer .p.pp strong,.grid4 .card .flyer .p.pp small{display:none}', $css);

        $js = file_get_contents($root . '/public/assets/tica-ui/js/tica.js');
        $this->assertStringContainsString("'<button class=\"save\" type=\"button\" data-save=", $js);
        $this->assertStringContainsString('<a class="get" href="\'+href+\'">Buy tickets</a>', $js);
    }
}
