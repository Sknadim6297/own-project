<?php

namespace Tests\Feature;

use Tests\TestCase;

class ToolsPageTest extends TestCase
{
    public function test_tools_page_uses_the_real_empty_catalogue(): void
    {
        $this->get(route('tools.index'))
            ->assertOk()
            ->assertSee('yk-heading-accent">Tools', false)
            ->assertSee('Showing 0 tools')
            ->assertSee('No published tools yet')
            ->assertSee('it will appear in this catalogue')
            ->assertSee('data-tools-cat-open', false)
            ->assertSee('yk-tools-cat__dialog', false)
            ->assertSee('yk-experts-filterbar', false)
            ->assertSee('yk-experts-filterbar__trigger', false)
            ->assertSee('data-pro-cats', false)
            ->assertSee('Categories')
            ->assertDontSee('yk-cat-head__tab', false)
            ->assertDontSee('catalog-section-nav', false)
            ->assertDontSee('yk-toolpage__hero', false)
            ->assertDontSee(route('tools.psychology'), false)
            ->assertSee('family=DM+Sans', false)
            ->assertSee('yuktione-tools-page.css', false)
            ->assertDontSee('Guided Meditation')
            ->assertDontSee('Anxiety Relief Toolkit')
            ->assertDontSee('Open Tool');
    }

    public function test_tools_search_and_category_stay_honest(): void
    {
        $this->get(route('tools.index', ['q' => 'Sleep', 'category' => 'not-a-category']))
            ->assertOk()
            ->assertSee('value="Sleep"', false)
            ->assertSee('No tools match these filters')
            ->assertSee('Clear filters');

        $this->get(route('tools.index', ['category' => 'mental-wellness']))
            ->assertOk()
            ->assertSee('Mental Wellness')
            ->assertSee('data-tools-cat-selected', false)
            ->assertSee('Mental Wellness')
            ->assertSee('aria-selected="true"', false)
            ->assertSee('No tools match these filters');
    }
}
