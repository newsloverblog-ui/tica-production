<?php

namespace Tests\Unit;

use App\Support\NigeriaLocations;
use PHPUnit\Framework\TestCase;

/** One spelling per place, so "owerri" and "Owerri" aren't two cities. */
class NigeriaLocationsTest extends TestCase
{
    public function test_listed_cities_get_the_listed_spelling(): void
    {
        $this->assertSame('Owerri', NigeriaLocations::city('owerri'));
        $this->assertSame('Owerri', NigeriaLocations::city('  OWERRI '));
        $this->assertSame('Port Harcourt', NigeriaLocations::city('port  harcourt'));
        $this->assertSame('Ado-Ekiti', NigeriaLocations::city('ado-ekiti'));
    }

    public function test_unlisted_towns_are_tidied(): void
    {
        $this->assertSame('Nkwerre', NigeriaLocations::city('nkwerre'));
        $this->assertSame('Ama Ekpe', NigeriaLocations::city('AMA EKPE'));
        $this->assertSame('McCarthy Town', NigeriaLocations::city('McCarthy Town'));
        $this->assertNull(NigeriaLocations::city(null));
        $this->assertSame('', NigeriaLocations::city('   '));
    }

    public function test_states_and_their_other_spellings(): void
    {
        $this->assertSame('Imo', NigeriaLocations::state('imo state'));
        $this->assertSame('Abuja (FCT)', NigeriaLocations::state('FCT'));
        $this->assertSame('Akwa Ibom', NigeriaLocations::state('akwa ibom'));
        $this->assertCount(37, NigeriaLocations::STATES);
    }

    public function test_builder_and_catalog_use_the_list(): void
    {
        $root = dirname(__DIR__, 2);
        $catalog = (string) file_get_contents($root . '/app/Services/TicaUi/EventCatalog.php');
        $this->assertStringContainsString("'nigeriaStates' => NigeriaLocations::STATES,", $catalog);
        $this->assertStringContainsString('NigeriaLocations::city((string) $content->city)', $catalog);
        $save = (string) file_get_contents($root . '/app/Http/Controllers/FrontEnd/TicaOrganizerController.php');
        $this->assertStringContainsString("NigeriaLocations::city(\$validated['city'] ?? null)", $save);
        $view = (string) file_get_contents($root . '/resources/views/tica-ui/pages/create.blade.php');
        $this->assertStringContainsString('<select id="c-state-sel" hidden></select>', $view);
        $this->assertStringContainsString('<select id="c-city-sel" hidden></select>', $view);
    }
}
