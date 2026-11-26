<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class KennyRebrandTest extends TestCase
{
    use RefreshDatabase;

    public function test_initial_html_has_unique_metadata_for_crawlers_on_all_public_pages(): void
    {
        $titles = [];
        foreach (['/', '/inventory', '/about', '/our-team', '/contact', '/warranty', '/guarantee', '/nationwide-delivery', '/privacy-policy', '/cookie-policy', '/terms'] as $path) {
            $response = $this->get($path)->assertOk();
            $response->assertSee('https://kennysfriendlyauto.com'.$path, false);
            $response->assertSee('property="og:image"', false);
            $response->assertSee('name="description"', false);
            $response->assertDontSee('Selective Wheels')->assertDontSee('selectivewheelspa.com')->assertDontSee('Windber');
            preg_match('~<title[^>]*>(.*?)</title>~s', $response->getContent(), $matches);
            $this->assertNotEmpty($matches[1] ?? '');
            $titles[] = $matches[1];
        }
        $this->assertCount(count($titles), array_unique($titles));
    }

    public function test_error_pages_offer_branded_navigation_without_exception_details(): void
    {
        foreach (['/missing-kenny-page' => 404, '/finance' => 410] as $path => $status) {
            $this->get($path)->assertStatus($status)
                ->assertSee(config('site.name'))
                ->assertSee('Browse vehicles')
                ->assertSee('name="robots" content="noindex"', false)
                ->assertDontSee('Stack trace');
        }
    }

    public function test_robots_uses_the_configured_origin_and_blocks_admin(): void
    {
        $this->assertFileDoesNotExist(public_path('robots.txt'));
        $this->get('/robots.txt')->assertOk()
            ->assertSee('Sitemap: https://kennysfriendlyauto.com/sitemap.xml', false)
            ->assertSee('Disallow: /admin', false);
    }

    public function test_embedded_maps_reject_a_short_link_while_the_directions_link_accepts_it(): void
    {
        config(['services.usebasin.endpoint' => 'https://usebasin.com/f/0123456789']);
        $this->artisan('app:integrations:check')->assertSuccessful();
        config(['site.maps_embed_url' => 'https://maps.app.goo.gl/YhhgUXfCWmFvCMpP7']);
        $this->artisan('app:integrations:check')->expectsOutputToContain('SITE_MAPS_EMBED_URL')->assertFailed();
    }
}
