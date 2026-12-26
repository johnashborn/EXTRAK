<?php

namespace Tests\Feature;

use App\Enums\ServiceState;
use App\Models\ActivityLog;
use App\Models\Barangay;
use App\Models\BeneficiarySector;
use App\Models\Campus;
use App\Models\Category;
use App\Models\Document;
use App\Models\Municipality;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RepositoryTest extends TestCase
{
    use RefreshDatabase;

    private function campus(string $name = 'Main'): Campus
    {
        return Campus::create(['name' => $name, 'municipality' => $name]);
    }

    private function published(array $attributes = [], ?Campus $campus = null): Service
    {
        return Service::factory()->published()->for($campus ?? $this->campus('Campus '.uniqid()))
            ->create($attributes + ['end_date' => '2026-03-01']);
    }

    public function test_lists_published_only(): void
    {
        $campus = $this->campus();
        $this->published(['title' => 'Published thing'], $campus);
        Service::factory()->for($campus)->create(['title' => 'Draft thing']);
        $deleted = $this->published(['title' => 'Deleted thing'], $campus);
        $deleted->delete();

        $this->actingAs(User::factory()->extensionDirector($campus)->create())
            ->get(route('services.index'))
            ->assertOk()
            ->assertSee('Published thing')
            ->assertDontSee('Draft thing')
            ->assertDontSee('Deleted thing');
    }

    public function test_filters_apply_live_with_a_plain_form_as_fallback(): void
    {
        $campus = $this->campus();
        $this->published(['title' => 'Published thing'], $campus);

        // app.js swaps these parts in place; the form still submits normally when JavaScript is off.
        $this->actingAs(User::factory()->extensionDirector($campus)->create())
            ->get(route('services.index', ['q' => 'Published']))
            ->assertOk()
            ->assertSee('x-data="liveFilters"', false)
            ->assertSeeInOrder(['data-live="export"', 'method="GET"', 'type="submit"', 'data-live="clear"', 'data-live="count"', 'data-live="results"', 'Published thing'], false)
            ->assertSee(e(route('exports.consolidated', ['q' => 'Published'])), false);
    }

    public function test_a_filter_that_came_with_a_link_is_named_kept_and_removable(): void
    {
        $campus = Campus::create(['name' => 'Main', 'municipality' => 'Main']);
        $health = Category::create(['name' => 'Health']);
        $this->published(['title' => 'Clinic day', 'category_id' => $health->id], $campus);

        $this->actingAs(User::factory()->president()->create())
            ->get(route('services.index', ['category_id' => $health->id, 'year' => 2026]))
            ->assertOk()
            ->assertSee('Category: Health')
            ->assertSee('<input type="hidden" name="category_id" value="'.$health->id.'">', false)
            ->assertSee('href="'.route('services.index', ['year' => 2026]).'"', false);

        $this->get(route('services.index'))->assertDontSee('name="category_id"', false);
    }

    public function test_filter_bar_shows_only_search_campus_department_and_year(): void
    {
        $response = $this->actingAs(User::factory()->extensionDirector($this->campus())->create())
            ->get(route('services.index'))
            ->assertOk();

        foreach (['q', 'campus_id', 'department_id', 'year'] as $shown) {
            $response->assertSee('name="'.$shown.'"', false);
        }
        foreach (['category_id', 'municipality_id', 'sector_id', 'sort'] as $removed) {
            $response->assertDontSee('name="'.$removed.'"', false);
        }
    }

    public function test_search_matches_title_code_and_barangay(): void
    {
        $municipality = Municipality::create(['psgc_code' => '1', 'name' => 'Carmen', 'latitude' => 9.8, 'longitude' => 124.1]);
        $barangay = Barangay::create(['psgc_code' => '2', 'municipality_id' => $municipality->id, 'name' => 'Poblacion Norte', 'latitude' => 9.8, 'longitude' => 124.1]);
        $this->published(['title' => 'Coastal cleanup', 'code' => 'BISU-AAA-1']);
        $this->published(['title' => 'Sewing class', 'code' => 'BISU-ZZZ-9']);
        $byPlace = $this->published(['title' => 'Farm visit']);
        $byPlace->barangays()->attach($barangay);

        $this->actingAs(User::factory()->president()->create());

        $this->get(route('services.index', ['q' => 'COASTAL']))->assertSee('Coastal cleanup')->assertDontSee('Sewing class');
        $this->get(route('services.index', ['q' => 'zzz-9']))->assertSee('Sewing class')->assertDontSee('Coastal cleanup');
        $this->get(route('services.index', ['q' => 'poblacion']))->assertSee('Farm visit')->assertDontSee('Sewing class');
    }

    public function test_filters_by_campus_year_category_municipality_and_sector(): void
    {
        $campusA = $this->campus('Alpha');
        $category = Category::create(['name' => 'Health']);
        $municipality = Municipality::create(['psgc_code' => '1', 'name' => 'Loay', 'latitude' => 9.8, 'longitude' => 124.1]);
        $sector = BeneficiarySector::create(['name' => 'Farmers', 'is_custom' => false, 'position' => 1]);

        $target = $this->published(['title' => 'Target', 'category_id' => $category->id, 'municipality_id' => $municipality->id, 'end_date' => '2025-06-01'], $campusA);
        $target->sectors()->attach($sector);
        $this->published(['title' => 'Other', 'end_date' => '2026-06-01']);

        $this->actingAs(User::factory()->president()->create());

        foreach ([
            ['campus_id' => $campusA->id],
            ['year' => 2025],
            ['category_id' => $category->id],
            ['municipality_id' => $municipality->id],
            ['sector_id' => $sector->id],
        ] as $filter) {
            $this->get(route('services.index', $filter))->assertSee('Target')->assertDontSee('Other');
        }
    }

    public function test_sort_by_people_reached(): void
    {
        $this->published(['title' => 'Big one', 'beneficiaries' => 900, 'end_date' => '2025-01-01']);
        $this->published(['title' => 'Small one', 'beneficiaries' => 10, 'end_date' => '2026-01-01']);

        $this->actingAs(User::factory()->president()->create());

        $this->get(route('services.index'))->assertSeeInOrder(['Small one', 'Big one']);
        $this->get(route('services.index', ['sort' => 'reached']))->assertSeeInOrder(['Big one', 'Small one']);
    }

    public function test_sort_by_oldest_and_title(): void
    {
        $this->published(['title' => 'Alpha', 'end_date' => '2026-01-01']);
        $this->published(['title' => 'Zulu', 'end_date' => '2025-01-01']);

        $this->actingAs(User::factory()->president()->create());

        $this->get(route('services.index'))->assertSeeInOrder(['Alpha', 'Zulu']);
        $this->get(route('services.index', ['sort' => 'oldest']))->assertSeeInOrder(['Zulu', 'Alpha']);

        $this->published(['title' => 'Bravo', 'end_date' => '2024-01-01']);
        $this->published(['title' => 'Aardvark', 'end_date' => '2027-01-01']);
        $this->get(route('services.index', ['sort' => 'title']))->assertSeeInOrder(['Aardvark', 'Alpha', 'Bravo', 'Zulu']);
    }

    public function test_bad_filter_values_do_not_error(): void
    {
        $this->actingAs(User::factory()->president()->create());

        foreach (['q[]=x', 'sort[]=x', 'campus_id=abc', 'sort=bogus', 'year[]=1'] as $query) {
            $this->get('/services?'.$query)->assertRedirect(route('services.index'));
        }
        $this->followingRedirects()->get('/services?q[]=x')->assertOk()->assertSee('were left out');
    }

    public function test_paginates_ten_and_keeps_query_string(): void
    {
        Service::factory()->published()->for($this->campus())->count(11)->create(['end_date' => '2026-03-01']);

        $response = $this->actingAs(User::factory()->president()->create())
            ->get(route('services.index', ['sort' => 'title']))
            ->assertSee('sort=title&amp;page=2', false)
            ->assertSee('Showing 1 to 10 of 11');
        $this->assertCount(10, $response->viewData('services'));
    }

    public function test_record_page_shows_history_and_documents(): void
    {
        $campus = $this->campus();
        $uploader = User::factory()->extensionDirector($campus)->create(['name' => 'Una Uploader']);
        $service = $this->published(['title' => 'History subject', 'encoded_by' => $uploader->id, 'published_by' => $uploader->id], $campus);
        $document = Document::factory()->for($service)->create(['original_name' => 'attendance.pdf', 'kind' => 'attendance', 'copy_type' => 'scanned']);
        ActivityLog::create([
            'user_id' => $uploader->id, 'action' => 'updated', 'subject_type' => $service->getMorphClass(),
            'subject_id' => $service->id, 'changes' => ['partners' => ['a', 'b']],
        ]);

        $this->actingAs($uploader)->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('Encoded by')
            ->assertSee('Published by')
            ->assertSee('Una Uploader')
            ->assertSee('Updated')
            ->assertSee('Changed: Partners')
            ->assertSee('Attendance sheet')
            ->assertSee('attendance.pdf')
            ->assertSee('Scanned copy')
            ->assertSee(route('documents.download', $document), false);
    }

    public function test_buttons_follow_permissions(): void
    {
        $campus = $this->campus();
        $service = $this->published([], $campus);

        $this->actingAs(User::factory()->president()->create())->get(route('services.show', $service))
            ->assertSee('Delete')->assertDontSee('Edit');

        $this->actingAs(User::factory()->extensionDirector($campus)->create())->get(route('services.show', $service))
            ->assertSee('Edit')->assertDontSee('Delete');
    }

    public function test_other_campus_draft_is_not_listed_or_reachable(): void
    {
        $draft = Service::factory()->for($this->campus('Other'))->create(['title' => 'Secret draft', 'state' => ServiceState::Draft]);
        $user = User::factory()->extensionDirector($this->campus('Mine'))->create();

        $this->actingAs($user)->get(route('services.index'))->assertDontSee('Secret draft');
        $this->actingAs($user)->get(route('services.show', $draft))->assertNotFound();
    }
}
