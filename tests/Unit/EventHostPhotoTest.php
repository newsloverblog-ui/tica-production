<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** The event page's "Hosted by" card shows the organiser's profile photo when they have one. */
class EventHostPhotoTest extends TestCase
{
    private function file(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $path);
    }

    public function test_catalog_sends_the_organiser_photo(): void
    {
        $catalog = $this->file('app/Services/TicaUi/EventCatalog.php');
        $this->assertStringContainsString("'byPhoto' => \$organizer?->avatar_url,", $catalog);
    }

    public function test_host_card_uses_the_photo_and_keeps_the_initial_as_fallback(): void
    {
        $js = $this->file('public/assets/tica-ui/js/tica.js');
        $this->assertStringContainsString("<div class=\"host\"><i'+(e.byPhoto?' class=\"has-photo\"':'')+'>'+esc(e.by[0].toUpperCase())", $js);
        $this->assertStringContainsString("<img src=\"'+esc(e.byPhoto)+'\" alt=\"\"", $js);
        $this->assertStringContainsString("this.parentNode.classList.remove(\\'has-photo\\');this.remove()", $js);

        $css = $this->file('public/assets/tica-ui/css/tica.css');
        $this->assertStringContainsString('.host i img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover', $css);
    }
}
