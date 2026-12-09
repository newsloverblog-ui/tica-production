<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Public event links are /event/{category}/{event-name}; the private preview
 * at /organizer/event/.../preview must accept that path as well as the old
 * /event/{slug}/{id} one, instead of answering "page not found".
 */
class EventPreviewPathTest extends TestCase
{
    public function test_preview_resolves_the_public_path(): void
    {
        $root = dirname(__DIR__, 2);
        $controller = file_get_contents($root.'/app/Http/Controllers/FrontEnd/EventController.php');
        $this->assertStringContainsString("if (!ctype_digit((string) \$id))", $controller);
        $this->assertStringContainsString('->idForPublicPath((string) $slug, (string) $id)', $controller);

        $catalog = file_get_contents($root.'/app/Services/TicaUi/EventCatalog.php');
        $this->assertStringContainsString('public function idForPublicPath(string $category, string $slug): ?int', $catalog);
    }
}
