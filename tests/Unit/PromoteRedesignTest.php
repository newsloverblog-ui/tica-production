<?php

namespace Tests\Unit;

use Tests\TestCase;

class PromoteRedesignTest extends TestCase
{
    public function test_organiser_promote_page_has_tool_cards_and_side_panels(): void
    {
        $view = file_get_contents(resource_path('views/tica-ui/pages/dashboard.blade.php'));
        $client = file_get_contents(public_path('assets/tica-ui/js/tica.js'));

        foreach (['data-prnew="choose"', 'data-prnew="code"', 'data-prnew="link"', 'data-prnew="featured"', 'id="pr-feat-dlg"', 'id="pr-choose-dlg"', 'data-prfilter="feat"', 'id="pv-package-cards"'] as $hook) {
            $this->assertStringContainsString($hook, $view);
        }
        $this->assertStringContainsString('pr-drawer" id="pr-code-dlg"', $view);
        $this->assertStringContainsString('prOpenFeatured(selectedPlan.dataset.selectPromotionPlan)', $client);
        // Featured placements go straight to Paystack after the campaign is reserved.
        $this->assertStringContainsString("'/tica-api/organizer/promotions/'+id+'/checkout'", $client);
        $this->assertStringContainsString("'id' => (int) \$campaign->id", file_get_contents(app_path('Http/Controllers/FrontEnd/TicaWorkspaceController.php')));
    }

    public function test_admin_plan_cards_and_performance_share_one_page(): void
    {
        $catalog = file_get_contents(resource_path('views/backend/tica/promotions/catalog.blade.php'));
        $analytics = file_get_contents(resource_path('views/backend/tica/promotions/analytics.blade.php'));
        $navigation = file_get_contents(resource_path('views/backend/partials/side-navbar.blade.php'));

        $this->assertStringContainsString('class="po-plan-grid"', $catalog);
        $this->assertStringContainsString("@include('backend.tica.promotions.analytics')", $catalog);
        $this->assertStringContainsString('id="promotion-statistics"', $analytics);
        $this->assertStringNotContainsString('Campaign operations', $navigation);
        $this->assertStringNotContainsString('Plan analytics', $navigation);
    }
}
