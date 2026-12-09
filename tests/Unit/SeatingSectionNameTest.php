<?php

namespace Tests\Unit;

use App\Http\Controllers\FrontEnd\TicaOrganizerController;
use PHPUnit\Framework\TestCase;

/**
 * Publishing an event with two reserved ticket types failed with a server
 * error: both started with a "Main floor" section and section names must be
 * unique per event. Repeated names are now renamed instead.
 */
class SeatingSectionNameTest extends TestCase
{
    private function names(array $pairs): array
    {
        $controller = (new \ReflectionClass(TicaOrganizerController::class))->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod(TicaOrganizerController::class, 'uniqueSectionName');
        $method->setAccessible(true);
        $used = [];
        $out = [];
        foreach ($pairs as [$name, $ticket]) {
            $out[] = $method->invokeArgs($controller, [$name, $ticket, &$used]);
        }
        return $out;
    }

    public function test_repeated_section_names_get_the_ticket_type_added(): void
    {
        $names = $this->names([['Main floor', 'Regular'], ['Main floor', 'VIP'], ['Main floor', 'VIP'], ['main floor', '']]);
        $this->assertSame('Main floor', $names[0]);
        $this->assertSame('Main floor – VIP', $names[1]);
        $this->assertSame('Main floor 2', $names[2]);
        $this->assertSame('main floor 3', $names[3]);
        $this->assertCount(4, array_unique(array_map('mb_strtolower', $names)));
    }

    public function test_blank_names_fall_back_to_main_floor(): void
    {
        $this->assertSame(['Main floor'], $this->names([['  ', 'Regular']]));
    }

    public function test_new_sections_are_named_after_their_ticket_type(): void
    {
        $js = file_get_contents(dirname(__DIR__, 2).'/public/assets/tica-ui/js/tica.js');
        $this->assertStringNotContainsString("seatSection(tier,'Main floor',3,10)", $js);
        $this->assertStringContainsString("seatSection(tier,((tier.querySelector(':scope>.inp input')||{}).value||'').trim()||'Main floor',3,10)", $js);
    }
}
