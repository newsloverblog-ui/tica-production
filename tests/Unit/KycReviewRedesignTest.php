<?php

namespace Tests\Unit;

use App\Http\Controllers\BackEnd\Organizer\OrganizerKycReviewController;
use PHPUnit\Framework\TestCase;

/**
 * The identity check review shows each document as a preview, marks files
 * that were lost before durable storage as needing a new upload, and lets the
 * admin ask for new documents in one step.
 */
class KycReviewRedesignTest extends TestCase
{
    public function test_review_page_marks_lost_files_and_offers_a_resubmit_decision(): void
    {
        $root = dirname(__DIR__, 2);
        $view = file_get_contents($root . '/resources/views/backend/end-user/organizer/kyc/show.blade.php');
        $this->assertStringContainsString('kyc-doc--lost', $view);
        $this->assertStringContainsString('value="resubmit"', $view);
        $this->assertStringContainsString('@disabled($lost > 0)', $view);

        $controller = file_get_contents($root . '/app/Http/Controllers/BackEnd/Organizer/OrganizerKycReviewController.php');
        $this->assertStringContainsString("Rule::in(['verified', 'rejected', 'resubmit'])", $controller);
        $this->assertStringContainsString("compact('submission', 'available')", $controller);
        $this->assertStringContainsString('upload your ID and proof of address again', OrganizerKycReviewController::RESUBMIT_NOTE);
    }
}
