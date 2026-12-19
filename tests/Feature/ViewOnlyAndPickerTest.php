<?php

namespace Tests\Feature;

use App\Enums\ServiceState;
use App\Models\Barangay;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ServiceFixtures;
use Tests\TestCase;

class ViewOnlyAndPickerTest extends TestCase
{
    use RefreshDatabase;
    use ServiceFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        $this->withoutVite();
        $this->setUpReferenceData();
    }

    public function test_other_campus_record_is_view_only(): void
    {
        $service = $this->completeService($this->balilihan, ServiceState::Published);
        $outsider = User::factory()->extensionDirector($this->calape)->create();

        $this->actingAs($outsider)->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('View only · Balilihan Campus record')
            ->assertDontSee(route('services.edit', $service), false);

        $this->actingAs($outsider)->get(route('services.edit', $service))->assertForbidden();
        $this->actingAs($outsider)->putJson(route('services.update', $service), $this->fullPayload())->assertForbidden();
    }

    public function test_own_campus_record_shows_edit_and_no_note(): void
    {
        $service = $this->completeService($this->balilihan, ServiceState::Published);
        $own = User::factory()->extensionDirector($this->balilihan)->create();

        $this->actingAs($own)->get(route('services.show', $service))
            ->assertOk()
            ->assertSee(route('services.edit', $service), false)
            ->assertDontSee('View only');
    }

    public function test_repository_rows_are_whole_row_links(): void
    {
        $service = $this->completeService($this->balilihan, ServiceState::Published);
        $url = route('services.show', $service);

        $html = $this->actingAs(User::factory()->president()->create())->get(route('services.index'))
            ->assertOk()
            ->getContent();

        // The row carries the record URL for the click handler.
        $this->assertSame(1, preg_match('/<tr class="row-open" data-href="([^"]*)">(.*?)<\/tr>/s', $html, $row));
        $this->assertSame($url, html_entity_decode($row[1]));

        // The title is the one real link, and it points at the record.
        preg_match_all('/<a [^>]*>/', $row[2], $anchors);
        $this->assertCount(1, $anchors[0]);
        $this->assertStringContainsString('class="title-link"', $anchors[0][0]);
        $this->assertStringContainsString('href="'.$url.'"', $anchors[0][0]);

        // Nothing in the row is hidden from screen readers.
        $this->assertStringNotContainsString('aria-hidden', $row[0]);

        // The campus is plain cell text.
        $this->assertStringContainsString('<td>'.e($this->balilihan->name).'</td>', $row[2]);
    }

    public function test_form_renders_a_checkbox_per_barangay_and_saves_checked_ones(): void
    {
        $second = Barangay::create([
            'psgc_code' => '0701205002', 'municipality_id' => $this->municipality->id, 'name' => 'Second Barangay',
            'latitude' => 9.8, 'longitude' => 124.1,
        ]);
        $uploader = User::factory()->extensionDirector($this->balilihan)->create();

        $html = $this->actingAs($uploader)->get(route('services.create'))->assertOk()->getContent();
        $this->assertStringContainsString('name="barangay_ids[]"', $html);
        $this->assertStringContainsString('barangayPicker(', $html);
        foreach ([$this->barangay, $second, $this->otherBarangay] as $barangay) {
            $this->assertStringContainsString($barangay->name, $html);
        }

        $this->actingAs($uploader)
            ->postJson(route('services.store'), $this->fullPayload(['intent' => 'draft', 'barangay_ids' => [$this->barangay->id, $second->id]]))
            ->assertOk();

        $this->assertEqualsCanonicalizing(
            [$this->barangay->id, $second->id],
            Service::latest('id')->firstOrFail()->barangays->pluck('id')->all()
        );
    }
}
