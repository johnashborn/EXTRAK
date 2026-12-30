<?php

namespace Tests\Feature;

use App\Models\Barangay;
use App\Models\Campus;
use App\Models\Municipality;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The text list of places under the map: at most five services a barangay with a link to the rest,
 * the repository's barangay filter that link opens, and the search box over the list.
 */
class MapPlacesListTest extends TestCase
{
    use RefreshDatabase;

    private function barangay(string $town = 'Ubay', string $name = 'Bood'): Barangay
    {
        $municipality = Municipality::firstOrCreate(['name' => $town], ['psgc_code' => 'm'.$town, 'latitude' => 10.0, 'longitude' => 124.4]);

        return Barangay::create(['psgc_code' => 'b'.$town.$name, 'municipality_id' => $municipality->id, 'name' => $name]);
    }

    private function services(Barangay $barangay, int $count, Campus $campus, string $year = '2026'): void
    {
        foreach (range(1, $count) as $i) {
            Service::factory()->published()->for($campus)
                ->create(['title' => "Service {$i}", 'end_date' => sprintf('%s-%02d-01', $year, $i), 'municipality_id' => $barangay->municipality_id])
                ->barangays()->attach($barangay);
        }
    }

    public function test_a_barangay_lists_its_five_newest_services_and_links_to_the_rest(): void
    {
        $campus = Campus::factory()->create();
        $bood = $this->barangay();
        $this->services($bood, 7, $campus);
        $this->actingAs(User::factory()->president()->create());

        $html = $this->get(route('map.index'))->assertOk()->getContent();
        $list = substr($html, strpos($html, 'id="places-title"'));

        foreach ([7, 6, 5, 4, 3] as $i) {
            $this->assertStringContainsString(">Service {$i}</a>", $list);
        }
        $this->assertStringNotContainsString('>Service 2</a>', $list);
        $this->assertStringNotContainsString('>Service 1</a>', $list);
        $this->assertStringContainsString('See all 7 services in Bood', $list);
        $this->assertStringContainsString(e(route('services.index', ['barangay_id' => $bood->id])), $list);
    }

    public function test_the_see_all_link_keeps_the_map_filters(): void
    {
        $campus = Campus::factory()->create();
        $bood = $this->barangay();
        $this->services($bood, 6, $campus);
        $this->actingAs(User::factory()->president()->create());

        $html = $this->get(route('map.index', ['campus_id' => $campus->id, 'year' => 2026]))->assertOk()->getContent();

        $this->assertStringContainsString(e(route('services.index', ['campus_id' => $campus->id, 'year' => 2026, 'barangay_id' => $bood->id])), $html);
    }

    public function test_each_pin_carries_the_repository_link_for_all_its_services(): void
    {
        $campus = Campus::factory()->create();
        $bood = $this->barangay();
        $this->services($bood, 7, $campus);
        $this->actingAs(User::factory()->president()->create());

        $pin = $this->getJson(route('map.data', ['campus_id' => $campus->id]))->assertOk()->json('data.0');

        $this->assertCount(7, $pin['services']);
        $this->assertSame(route('services.index', ['campus_id' => $campus->id, 'barangay_id' => $bood->id]), $pin['all_url']);
        $this->get(route('map.index'))->assertSee('data-listed="5"', false);
    }

    public function test_five_or_fewer_services_show_no_see_all_link(): void
    {
        $bood = $this->barangay();
        $this->services($bood, 5, Campus::factory()->create());
        $this->actingAs(User::factory()->president()->create());

        $html = $this->get(route('map.index'))->assertOk()->getContent();

        $this->assertStringContainsString('>Service 1</a>', $html);
        $this->assertStringNotContainsString('See all', $html);
    }

    public function test_each_town_carries_its_town_and_barangay_names_for_the_search_box(): void
    {
        $campus = Campus::factory()->create();
        $this->services($this->barangay('Ubay', 'Bood'), 1, $campus);
        $this->services($this->barangay('Ubay', 'San Pascual'), 1, $campus);
        $this->actingAs(User::factory()->president()->create());

        $this->get(route('map.index'))->assertOk()
            ->assertSee('x-data="placeSearch"', false)
            ->assertSee('Find a town or barangay')
            ->assertSee('data-search="ubay|bood|san pascual"', false);
    }

    public function test_the_repository_filters_by_barangay_and_names_it_in_a_chip(): void
    {
        $campus = Campus::factory()->create();
        $bood = $this->barangay('Ubay', 'Bood');
        $other = $this->barangay('Ubay', 'Camambugan');
        $this->services($bood, 1, $campus);
        Service::factory()->published()->for($campus)
            ->create(['title' => 'Elsewhere', 'end_date' => '2026-05-01', 'municipality_id' => $other->municipality_id])
            ->barangays()->attach($other);
        $this->actingAs(User::factory()->president()->create());

        $this->get(route('services.index', ['barangay_id' => $bood->id]))->assertOk()
            ->assertSee('Service 1')
            ->assertDontSee('Elsewhere')
            ->assertSee('Barangay: Bood, Ubay')
            ->assertSee('name="barangay_id" value="'.$bood->id.'"', false);
    }

    public function test_the_repository_ignores_a_barangay_id_that_is_not_a_number(): void
    {
        $this->actingAs(User::factory()->president()->create());

        $this->get(route('services.index', ['barangay_id' => 'abc']))->assertRedirect();
    }

    public function test_the_consolidated_report_names_the_barangay(): void
    {
        $campus = Campus::factory()->create();
        $bood = $this->barangay('Ubay', 'Bood');
        $this->services($bood, 1, $campus);
        $this->actingAs(User::factory()->president()->create());

        $this->get(route('exports.consolidated', ['barangay_id' => $bood->id]))->assertOk()
            ->assertSee('Bood, Ubay')
            ->assertSee('Service 1');
    }
}
