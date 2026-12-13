<?php

namespace Tests\Feature;

use Tests\TestCase;

class LandingTest extends TestCase
{
    public function test_page_has_the_campus_gate_drawing_and_loads_nothing_from_a_cdn(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('<div class="gate" aria-hidden="true">', false)
            ->assertDontSee('unpkg.com')
            ->assertDontSee('fonts.googleapis.com');
    }
}
