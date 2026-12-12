<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Nothing sends payouts automatically yet, so organisers aren't offered that choice. */
class PayoutChoiceHiddenTest extends TestCase
{
    public function test_dashboard_only_describes_payouts_on_request(): void
    {
        $view = (string) file_get_contents(dirname(__DIR__, 2) . '/resources/views/tica-ui/pages/dashboard.blade.php');
        $this->assertStringNotContainsString('name="od-sched" value="auto"', $view);
        $this->assertStringNotContainsString('<b>Automatically</b>', $view);
        $this->assertStringContainsString('<p class="od-paid-how"><b>You choose when.</b>', $view);
        // The page sits inside @verbatim, where Blade comments print as text.
        $this->assertStringNotContainsString('{{--', $view);
    }
}
