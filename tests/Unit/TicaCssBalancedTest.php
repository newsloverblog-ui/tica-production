<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** A lost closing brace silently scopes every later rule to the last open @media block. */
class TicaCssBalancedTest extends TestCase
{
    public function test_tica_css_braces_balance(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/tica-ui/css/tica.css');
        $css = (string) preg_replace('#/\*.*?\*/#s', '', $css);
        $depth = 0;
        $lowest = 0;
        foreach (str_split($css) as $char) {
            $depth += $char === '{' ? 1 : ($char === '}' ? -1 : 0);
            $lowest = min($lowest, $depth);
        }
        $this->assertSame(0, $lowest, 'tica.css closes a block that was never opened.');
        $this->assertSame(0, $depth, 'tica.css leaves a block open.');
    }
}
