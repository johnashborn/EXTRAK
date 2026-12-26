<?php

namespace Tests\Feature;

use Tests\TestCase;

class LandingTest extends TestCase
{
    public function test_page_leads_with_the_group_photo_and_loads_nothing_from_a_cdn(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('images/landing/riverside-1500.webp', false)
            ->assertSee('fetchpriority="high"', false)
            ->assertDontSee('unpkg.com')
            ->assertDontSee('fonts.googleapis.com');
    }

    public function test_animations_only_hold_the_page_when_the_device_allows_motion(): void
    {
        // The flag that hides parts until Motion plays them is set only when reduced motion is off.
        $this->get('/')->assertOk()
            ->assertSee("if (!matchMedia('(prefers-reduced-motion: reduce)').matches) document.documentElement.classList.add('lp-motion');", false);
    }

    public function test_every_landing_photo_exists_and_is_described(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        preg_match_all('#images/landing/([a-z-]+-\d+\.webp)#', $html, $files);
        $this->assertNotEmpty($files[1]);
        foreach (array_unique($files[1]) as $file) {
            $this->assertFileExists(public_path("images/landing/{$file}"));
        }

        // Every photo but the closing band's background says what it shows.
        preg_match_all('#<img src="[^"]*images/landing/[^"]*"[^>]*>#s', $html, $tags);
        $described = array_filter($tags[0], fn (string $tag) => preg_match('/alt="[^"]{10,}"/', $tag));
        $this->assertCount(count($tags[0]) - 1, $described);
    }
}
