<?php

namespace Tests;

class DesignPreviewTest extends \Illuminate\Foundation\Testing\TestCase
{
    public function test_concepts_are_static_noindex_and_do_not_expose_portal_records(): void
    {
        foreach (['a', 'b', 'c'] as $concept) {
            $this->get('/design-review/'.$concept)
                ->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')
                ->assertSee('Unavailable in this preview')->assertSee('AI imagery')
                ->assertSee('href="/login"', false)->assertDontSee('Demo School')
                ->assertDontSee('href="/access"', false);
        }
        $this->get('/design-review/d')->assertNotFound();
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_production_cannot_render_review_page(): void
    {
        $this->app['env'] = 'production';
        $this->get('/design-review/a')->assertNotFound();
    }
}
