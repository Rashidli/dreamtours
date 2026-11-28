<?php

namespace Tests\Feature;

use App\Http\Controllers\FrontPageController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Website error pages use the site's own header and footer; the admin keeps its page; a failure falls back safely. */
class FrontErrorPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_missing_website_page_shows_the_site_design_with_a_404(): void
    {
        $this->get('/no-such-page-here')->assertNotFound()
            ->assertSee('class="err-code"', false)->assertSee('Page not found')
            ->assertSee('Go to the home page')->assertSee('One-day tours')
            ->assertSee('<meta name="robots" content="noindex">', false)
            ->assertSee('/dreamtour/dist/main.css', false);
    }

    public function test_the_admin_keeps_its_own_error_page(): void
    {
        $this->get('/admin/no-such-page-here')->assertNotFound()->assertDontSee('class="err-code"', false)->assertSee('er-card', false);
    }

    public function test_if_the_site_design_cannot_render_the_self_contained_page_is_used(): void
    {
        $this->mock(FrontPageController::class)->shouldReceive('globals')->andThrow(new \RuntimeException('database down'));
        $this->get('/no-such-page-here')->assertNotFound()->assertDontSee('class="err-code"', false)->assertSee('Page not found');
    }
}
