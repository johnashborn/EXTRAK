<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ThemeTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_out_pages_have_the_dark_mode_button(): void
    {
        foreach (['/', '/login', '/terms'] as $path) {
            $this->assertThemeIsSetBeforeTheStyles($this->get($path)->assertOk()->getContent(), $path);
            $this->get($path)->assertSee('data-theme-toggle aria-label="Dark mode"', false);
        }
    }

    public function test_signed_in_pages_have_it_in_the_header_and_in_the_phone_menu(): void
    {
        $html = $this->actingAs(User::factory()->president()->create())->get('/dashboard')->assertOk()->getContent();

        $this->assertThemeIsSetBeforeTheStyles($html, '/dashboard');
        $this->assertStringContainsString('theme-in-header', $html);
        $this->assertStringContainsString('theme-in-menu', $html);
    }

    /**
     * Set any later, every page would flash white before it turns dark.
     */
    private function assertThemeIsSetBeforeTheStyles(string $html, string $path): void
    {
        $script = strpos($html, "const KEY = 'extrack-theme'");
        $styles = strpos($html, 'rel="stylesheet"');

        $this->assertNotFalse($script, $path);
        $this->assertNotFalse($styles, $path);
        $this->assertLessThan($styles, $script, $path);
    }
}
