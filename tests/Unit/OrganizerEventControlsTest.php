<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Organisers control their own events from the Events page: edit, change the
 * date, pause sales, cancel, delete and restore, and now also duplicate an
 * event as a draft and move a live event with no sales back to draft.
 */
class OrganizerEventControlsTest extends TestCase
{
    private function file(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $path);
    }

    public function test_duplicate_and_unpublish_are_routed_and_owner_scoped(): void
    {
        $routes = $this->file('routes/web.php');
        $this->assertStringContainsString("'/events/{id}/duplicate', 'FrontEnd\\TicaWorkspaceController@duplicateEvent'", $routes);
        $this->assertStringContainsString("'/events/{id}/unpublish', 'FrontEnd\\TicaWorkspaceController@unpublishEvent'", $routes);

        $controller = $this->file('app/Http/Controllers/FrontEnd/TicaWorkspaceController.php');
        $this->assertStringContainsString("Event::query()->whereKey(\$id)->where('organizer_id', \$this->organizerId())->firstOrFail();\n    \$copy = \$duplicator->duplicate(\$source);", $controller);
        $this->assertStringContainsString('$duplicator->unpublish($this->ownedEvent($id));', $controller);

        $team = $this->file('config/tica_team.php');
        $this->assertStringContainsString("'TicaWorkspaceController@duplicateEvent' => 'events.manage'", $team);
        $this->assertStringContainsString("'TicaWorkspaceController@unpublishEvent' => 'events.manage'", $team);
    }

    public function test_a_copy_is_a_fresh_draft_and_unpublishing_needs_no_sales(): void
    {
        $service = $this->file('app/Services/EventDuplicator.php');
        $this->assertStringContainsString("'status' => 0,", $service);
        $this->assertStringContainsString("'is_featured' => 'no',", $service);
        $this->assertStringContainsString("EventBuilderPrefill::soldFor(\$ticket) + EventBuilderPrefill::heldFor(\$ticket)", $service);
        $this->assertStringContainsString("People already have tickets or places for this event.", $service);
    }

    public function test_events_page_offers_every_control(): void
    {
        $js = $this->file('public/assets/tica-ui/js/tica.js');
        foreach (["eventActionButton('duplicate'", "eventActionButton('unpublish'", "eventActionButton('cancel'", "eventActionButton('archive'", "eventActionButton('restore'", "eventActionButton('uncancel'"] as $control) {
            $this->assertStringContainsString($control, $js);
        }
        $this->assertStringContainsString("'/duplicate').then", $js);
        $this->assertStringContainsString("This can\\'t be undone.", $js);
        $this->assertStringContainsString('Pause sales instead', $js);
        $this->assertStringContainsString("'canUnpublish' =>", $this->file('app/Services/TicaUi/OrganizerWorkspace.php'));
    }
}
