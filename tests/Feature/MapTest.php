<?php

namespace Tests\Feature;

use App\Models\Barangay;
use App\Models\Campus;
use App\Models\Category;
use App\Models\Municipality;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MapTest extends TestCase
{
    use RefreshDatabase;

    private function town(string $name = 'Carmen'): Municipality
    {
        return Municipality::create(['psgc_code' => 'm'.$name, 'name' => $name, 'latitude' => 9.80, 'longitude' => 124.20]);
    }

    private function barangay(Municipality $town, string $name = 'Poblacion', ?float $lat = null, ?float $lng = null): Barangay
    {
        return Barangay::create(['psgc_code' => 'b'.$town->name.$name, 'municipality_id' => $town->id, 'name' => $name, 'latitude' => $lat, 'longitude' => $lng]);
    }

    private function service(Barangay $barangay, array $attributes = [], bool $published = true, ?Campus $campus = null): Service
    {
        $factory = $published ? Service::factory()->published() : Service::factory();
        $service = $factory->for($campus ?? Campus::factory()->create())
            ->create($attributes + ['end_date' => '2026-03-01', 'municipality_id' => $barangay->municipality_id]);
        $service->barangays()->attach($barangay);

        return $service;
    }

    private function data(array $query = []): TestResponse
    {
        return $this->getJson(route('map.data', $query));
    }

    public function test_map_data_has_published_only(): void
    {
        $barangay = $this->barangay($this->town(), lat: 9.81, lng: 124.21);
        $published = $this->service($barangay, ['title' => 'Shown']);
        $this->service($barangay, ['title' => 'Hidden draft'], published: false);
        $this->service($barangay, ['title' => 'Hidden deleted'])->delete();
        $draft = $this->service($barangay, ['title' => 'Own campus draft'], published: false, campus: $published->campus);

        $this->actingAs(User::factory()->extensionDirector($published->campus)->create());
        $ids = collect($this->data()->assertOk()->json('data'))->pluck('services')->flatten(1)->pluck('id')->all();

        $this->assertSame([$published->id], $ids);
        $this->assertNotContains($draft->id, $ids);
    }

    public function test_falls_back_to_municipality_coordinates(): void
    {
        $town = $this->town();
        $own = $this->barangay($town, 'Own', 9.85, 124.25);
        $bare = $this->barangay($town, 'Bare');
        $this->service($own);
        $this->service($bare);

        $this->actingAs(User::factory()->president()->create());
        $pins = collect($this->data()->assertOk()->json('data'))->keyBy('barangay_id');

        $this->assertEqualsWithDelta(9.85, $pins[$own->id]['lat'], 0.000001);
        $this->assertEqualsWithDelta(124.25, $pins[$own->id]['lng'], 0.000001);

        $dLat = abs($pins[$bare->id]['lat'] - 9.80);
        $dLng = abs($pins[$bare->id]['lng'] - 124.20);
        $this->assertGreaterThan(0, max($dLat, $dLng));
        $distance = hypot($dLat, $dLng);
        $this->assertGreaterThanOrEqual(0.002, $distance);
        $this->assertLessThanOrEqual(0.01, $distance);

        $again = collect($this->data()->json('data'))->keyBy('barangay_id');
        $this->assertSame($pins[$bare->id]['lat'], $again[$bare->id]['lat']);
        $this->assertSame($pins[$bare->id]['lng'], $again[$bare->id]['lng']);
    }

    public function test_barangays_in_one_town_do_not_stack(): void
    {
        $town = $this->town();
        $this->service($this->barangay($town, 'A'));
        $this->service($this->barangay($town, 'B'));

        $this->actingAs(User::factory()->president()->create());
        $pins = $this->data()->json('data');

        $this->assertNotSame([$pins[0]['lat'], $pins[0]['lng']], [$pins[1]['lat'], $pins[1]['lng']]);
    }

    public function test_filters_apply(): void
    {
        $barangay = $this->barangay($this->town(), lat: 9.8, lng: 124.2);
        $campusA = Campus::factory()->create();
        $campusB = Campus::factory()->create();
        $cat = Category::create(['name' => 'Health']);
        $other = Category::create(['name' => 'Farming']);
        $match = $this->service($barangay, ['category_id' => $cat->id, 'end_date' => '2025-06-01'], campus: $campusA);
        $this->service($barangay, ['category_id' => $other->id, 'end_date' => '2025-06-01'], campus: $campusA);
        $this->service($barangay, ['category_id' => $cat->id, 'end_date' => '2025-06-01'], campus: $campusB);
        $this->service($barangay, ['category_id' => $cat->id, 'end_date' => '2026-06-01'], campus: $campusA);

        $this->actingAs(User::factory()->president()->create());
        $response = $this->data(['campus_id' => $campusA->id, 'category_id' => $cat->id, 'year' => 2025])->assertOk();

        $this->assertSame([$match->id], collect($response->json('data'))->pluck('services')->flatten(1)->pluck('id')->all());
    }

    public function test_response_uses_standard_shape(): void
    {
        $barangay = $this->barangay($this->town('Bool'), 'Tagbilaran', 9.8, 124.2);
        $service = $this->service($barangay);

        $this->actingAs(User::factory()->president()->create());
        $response = $this->data()->assertOk()->assertJsonStructure([
            'data' => [['barangay_id', 'name', 'municipality', 'lat', 'lng', 'colour',
                'services' => [['id', 'code', 'title', 'campus', 'end_date', 'url']]]],
            'meta',
        ]);

        $this->assertSame(route('services.show', $service), $response->json('data.0.services.0.url'));
    }

    public function test_pin_colour_follows_campus_config_and_mixed_campuses_are_neutral(): void
    {
        $barangay = $this->barangay($this->town(), lat: 9.8, lng: 124.2);
        $bilar = Campus::factory()->create(['name' => 'Bilar', 'code' => 'BIL']);
        $calape = Campus::factory()->create(['name' => 'Calape', 'code' => 'CAL']);
        $this->service($barangay, campus: $bilar);

        $this->actingAs(User::factory()->president()->create());
        $this->assertSame(config('extrack.campus_colours.BIL'), $this->data()->json('data.0.colour'));

        $this->service($barangay, campus: $calape);
        $this->assertSame(config('extrack.campus_colour_neutral'), $this->data()->json('data.0.colour'));
    }

    public function test_bad_params_are_422_not_500(): void
    {
        $this->actingAs(User::factory()->president()->create());

        foreach (['campus_id' => 'abc', 'category_id' => '99999', 'year' => 'x'] as $key => $value) {
            $this->data([$key => $value])->assertStatus(422)->assertJsonStructure(['message', 'errors']);
        }
        $this->data(['year' => [1]])->assertStatus(422);
        $this->data(['campus_id' => [1]])->assertStatus(422);
    }

    public function test_page_redirects_with_warning_on_bad_params(): void
    {
        $this->actingAs(User::factory()->president()->create());

        $this->get('/map?year[]=1')->assertRedirect(route('map.index'))->assertSessionHasErrors('year');
        $this->get('/map?campus_id=zzz')->assertRedirect(route('map.index'));
    }

    public function test_page_loads_with_text_list_and_empty_state(): void
    {
        $barangay = $this->barangay($this->town('Bool'), 'Tagbilaran', 9.8, 124.2);
        $campus = Campus::factory()->create();

        $this->actingAs(User::factory()->extensionDirector($campus)->create())
            ->get(route('map.index'))->assertOk()->assertSee('No published services match');

        $this->service($barangay, campus: $campus);
        $this->actingAs(User::factory()->president()->create())
            ->get(route('map.index'))->assertOk()->assertSee('Tagbilaran')->assertSee('Bool')->assertSee('1 service');
    }

    public function test_filters_apply_live_with_a_plain_form_as_fallback(): void
    {
        $campus = Campus::factory()->create();

        // app.js swaps these parts and map.js reloads the pins; the form still submits normally when JavaScript is off.
        $this->actingAs(User::factory()->president()->create())
            ->get(route('map.index', ['campus_id' => $campus->id]))->assertOk()
            ->assertSee('x-data="liveFilters"', false)
            ->assertSeeInOrder(['method="GET"', 'type="submit"', 'data-live="clear"', 'Clear filters', 'id="service-map"', 'data-live="places-count"', 'data-live="places"'], false);
    }

    public function test_places_are_grouped_by_municipality_and_a_shared_service_counts_once(): void
    {
        $dauis = $this->town('Dauis');
        $biking = $this->barangay($dauis, 'Biking');
        $catarman = $this->barangay($dauis, 'Catarman');
        $shared = $this->service($biking, ['title' => 'Shared service']);
        $shared->barangays()->attach($catarman);
        $this->service($this->barangay($this->town('Balilihan'), 'Magsija'));

        $this->actingAs(User::factory()->president()->create());
        $page = $this->get(route('map.index'))->assertOk();

        $towns = $page->viewData('towns');
        $this->assertSame(['Balilihan', 'Dauis'], array_column($towns, 'name'));
        $this->assertSame([1, 1], array_column($towns, 'service_count'));
        $this->assertSame(['Biking', 'Catarman'], array_column($towns[1]['places'], 'name'));

        $page->assertSeeTextInOrder(['3 places', 'Balilihan', '1 place', '1 service', 'Magsija', 'Dauis', '2 places', '1 service', 'Biking', 'Shared service', 'Catarman', 'Shared service']);
        $this->assertSame(2, substr_count($page->getContent(), '<details class="map-town" data-search="'));
        $this->assertStringNotContainsString('<details class="map-town" open', $page->getContent());
    }

    public function test_map_follows_the_view_published_permission(): void
    {
        config(['extrack.permissions.view_published' => ['president']]);
        $campus = Campus::factory()->create();

        $this->actingAs(User::factory()->extensionDirector($campus)->create());
        $this->get(route('map.index'))->assertForbidden();
        $this->data()->assertForbidden();

        $this->actingAs(User::factory()->president()->create());
        $this->get(route('map.index'))->assertOk();
    }

    public function test_page_exposes_bohol_bounds_and_pins_fall_inside(): void
    {
        $town = $this->town();
        $this->service($this->barangay($town, 'Bare'));
        $this->service($this->barangay($town, 'Own', 9.85, 124.25));

        $this->actingAs(User::factory()->president()->create());
        $settings = config('extrack.map');

        $html = $this->get(route('map.index'))->assertOk()->getContent();
        preg_match('/data-map="([^"]*)"/', $html, $found);
        $this->assertSame($settings, json_decode(html_entity_decode($found[1]), true));

        [$south, $west] = $settings['bounds']['sw'];
        [$north, $east] = $settings['bounds']['ne'];
        $pins = $this->data()->json('data');
        $this->assertCount(2, $pins);
        foreach ($pins as $pin) {
            $this->assertGreaterThanOrEqual($south, $pin['lat']);
            $this->assertLessThanOrEqual($north, $pin['lat']);
            $this->assertGreaterThanOrEqual($west, $pin['lng']);
            $this->assertLessThanOrEqual($east, $pin['lng']);
        }
    }

    public function test_every_bohol_municipality_is_inside_the_map_bounds(): void
    {
        $settings = config('extrack.map');
        $rows = array_map('str_getcsv', file(database_path('data/bohol_municipalities.csv'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
        array_shift($rows);

        $this->assertNotEmpty($rows);
        foreach ($rows as [, $name, $lat, $lng]) {
            $this->assertGreaterThanOrEqual($settings['bounds']['sw'][0], (float) $lat, $name);
            $this->assertLessThanOrEqual($settings['bounds']['ne'][0], (float) $lat, $name);
            $this->assertGreaterThanOrEqual($settings['bounds']['sw'][1], (float) $lng, $name);
            $this->assertLessThanOrEqual($settings['bounds']['ne'][1], (float) $lng, $name);
        }
    }

    /** @param  list<array{float, float}>  $polygon */
    private function inside(float $lat, float $lng, array $polygon): bool
    {
        $in = false;
        for ($i = 0, $j = count($polygon) - 1; $i < count($polygon); $j = $i++) {
            [$latI, $lngI] = $polygon[$i];
            [$latJ, $lngJ] = $polygon[$j];
            if ((($lngI > $lng) !== ($lngJ > $lng)) && $lat < ($latJ - $latI) * ($lng - $lngI) / ($lngJ - $lngI) + $latI) {
                $in = ! $in;
            }
        }

        return $in;
    }

    public function test_page_exposes_outline_and_sea_colour_and_everything_is_inside_it(): void
    {
        $settings = config('extrack.map');
        $outline = $settings['outline'];
        $this->assertGreaterThanOrEqual(3, count($outline));

        $this->actingAs(User::factory()->president()->create());
        $html = $this->get(route('map.index'))->assertOk()->getContent();
        preg_match('/data-map="([^"]*)"/', $html, $found);
        $exposed = json_decode(html_entity_decode($found[1]), true);
        $this->assertSame($outline, $exposed['outline']);
        $this->assertSame($settings['sea'], $exposed['sea']);

        $rows = array_map('str_getcsv', file(database_path('data/bohol_municipalities.csv'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
        array_shift($rows);
        foreach ($rows as [, $name, $lat, $lng]) {
            $this->assertTrue($this->inside((float) $lat, (float) $lng, $outline), "$name is outside the outline");
            // a barangay without coordinates is moved up to 0.008 degrees from its town
            foreach ([[0.008, 0], [-0.008, 0], [0, 0.008], [0, -0.008]] as [$dLat, $dLng]) {
                $this->assertTrue($this->inside((float) $lat + $dLat, (float) $lng + $dLng, $outline), "$name offset is outside the outline");
            }
        }

        foreach ($outline as [$lat, $lng]) {
            $this->assertGreaterThanOrEqual($settings['bounds']['sw'][0], $lat);
            $this->assertLessThanOrEqual($settings['bounds']['ne'][0], $lat);
            $this->assertGreaterThanOrEqual($settings['bounds']['sw'][1], $lng);
            $this->assertLessThanOrEqual($settings['bounds']['ne'][1], $lng);
        }
    }

    public function test_pins_fall_inside_the_outline(): void
    {
        $outline = config('extrack.map.outline');
        $rows = array_map('str_getcsv', file(database_path('data/bohol_municipalities.csv'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
        array_shift($rows);
        foreach (array_slice($rows, 0, 12) as [$psgc, $name, $lat, $lng]) {
            $town = Municipality::create(['psgc_code' => $psgc, 'name' => $name, 'latitude' => $lat, 'longitude' => $lng]);
            $this->service($this->barangay($town, 'Bare'));
        }

        $this->actingAs(User::factory()->president()->create());
        $pins = $this->data()->json('data');
        $this->assertCount(12, $pins);
        foreach ($pins as $pin) {
            $this->assertTrue($this->inside($pin['lat'], $pin['lng'], $outline), $pin['municipality'].' pin is outside the outline');
        }
    }

    public function test_guests_cannot_see_the_map(): void
    {
        $this->get(route('map.index'))->assertRedirect(route('login'));
        $this->getJson(route('map.data'))->assertUnauthorized();
    }
}
