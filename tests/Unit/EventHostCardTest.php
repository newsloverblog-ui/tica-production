<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Event page "Hosted by" shows a card with the organiser, their status and a contact button. */
class EventHostCardTest extends TestCase
{
    public function test_hosted_by_is_a_card_with_contact_button_and_report_link(): void
    {
        $js = file_get_contents(dirname(__DIR__, 2).'/public/assets/tica-ui/js/tica.js');
        $this->assertStringContainsString('<div class="hostcard">', $js);
        $this->assertStringContainsString("(e.v?'Verified organiser':'Organiser')", $js);
        $this->assertStringContainsString('class="btn btn-line host-contact"', $js);
        $this->assertStringContainsString('<p class="host-report">', $js);

        $css = file_get_contents(dirname(__DIR__, 2).'/public/assets/tica-ui/css/tica.css');
        $this->assertStringContainsString('.hostcard{display:flex', $css);
    }
}
