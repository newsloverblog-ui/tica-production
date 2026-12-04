<?php

namespace Tests\Unit;

use App\Models\BasicSettings\SEO;
use PHPUnit\Framework\TestCase;

class SeoDescriptionTest extends TestCase
{
    public function test_compact_default_copy_does_not_replace_a_saved_description(): void
    {
        $seo = new SEO([
            'meta_description_home' => 'Best ticketing platform',
            'meta_description_event' => 'Event  Description',
        ]);

        $this->assertSame('Best ticketing platform', $seo->descriptionFor('home'));
        $this->assertSame('Event  Description', $seo->descriptionFor('event'));
    }

    public function test_empty_descriptions_allow_the_page_default(): void
    {
        $seo = new SEO(['meta_description_event' => ' <p> </p> ']);

        $this->assertNull($seo->descriptionFor('event'));
        $this->assertNull($seo->descriptionFor('home'));
    }
}
