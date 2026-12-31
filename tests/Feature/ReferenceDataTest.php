<?php

namespace Tests\Feature;

use App\Actions\Services\PublishService;
use App\Enums\ServiceState;
use App\Models\ActivityLog;
use App\Models\Barangay;
use App\Models\BeneficiarySector;
use App\Models\Category;
use App\Models\User;
use App\Services\MapPins;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ServiceFixtures;
use Tests\TestCase;

class ReferenceDataTest extends TestCase
{
    use RefreshDatabase;
    use ServiceFixtures;

    private User $president;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        $this->withoutVite();
        $this->setUpReferenceData();
        $this->president = User::factory()->president()->create();
    }

    public function test_hidden_category_not_offered_but_kept_on_records(): void
    {
        $uploader = User::factory()->extensionDirector($this->balilihan)->create();
        $hidden = Category::create(['name' => 'Old Category', 'is_hidden' => true]);
        $service = $this->completeService($this->balilihan, ServiceState::Published, [
            'category_id' => $hidden->id, 'department_id' => $this->baseDepartment()->id,
        ]);

        // New records are not offered it, and cannot pick it.
        $this->actingAs($uploader)->get(route('services.create'))->assertOk()->assertDontSee('Old Category');
        $this->actingAs($uploader)
            ->postJson(route('services.store'), $this->fullPayload(['intent' => 'draft', 'category_id' => $hidden->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('category_id');

        // The record keeps it: shown, offered selected on its edit form, and saving unchanged works.
        $this->actingAs($uploader)->get(route('services.show', $service))->assertSee('Old Category');
        $this->actingAs($uploader)->get(route('services.edit', $service))->assertSee('Old Category');
        $this->actingAs($uploader)
            ->putJson(route('services.update', $service), $this->fullPayload(['category_id' => $hidden->id, 'report_file' => null]))
            ->assertOk();
        $this->assertSame($hidden->id, $service->fresh()->category_id);
    }

    public function test_hidden_sector_and_barangay_are_kept_but_not_offered_for_new_picks(): void
    {
        $uploader = User::factory()->extensionDirector($this->balilihan)->create();
        $sector = BeneficiarySector::create(['name' => 'Old Sector', 'is_hidden' => true]);
        $barangay = Barangay::create([
            'psgc_code' => '0701205099', 'municipality_id' => $this->municipality->id, 'name' => 'Old Barangay', 'is_hidden' => true,
        ]);

        $this->actingAs($uploader)->get(route('services.create'))->assertDontSee('Old Sector')->assertDontSee('Old Barangay');
        $this->actingAs($uploader)
            ->postJson(route('services.store'), $this->fullPayload(['intent' => 'draft', 'sector_ids' => [$sector->id], 'barangay_ids' => [$barangay->id]]))
            ->assertUnprocessable()->assertJsonValidationErrors(['sector_ids.0', 'barangay_ids.0']);

        $service = $this->completeService($this->balilihan, ServiceState::Published, ['department_id' => $this->baseDepartment()->id]);
        $service->sectors()->attach($sector->id);
        $service->barangays()->attach($barangay->id);

        $this->actingAs($uploader)->get(route('services.edit', $service))->assertSee('Old Sector')->assertSee('Old Barangay');
        $this->actingAs($uploader)
            ->putJson(route('services.update', $service), $this->fullPayload([
                'sector_ids' => [$sector->id], 'barangay_ids' => [$barangay->id], 'report_file' => null,
            ]))->assertOk();
    }

    public function test_only_president_manages_reference_data(): void
    {
        foreach ([
            User::factory()->extensionDirector($this->balilihan)->create(),
            User::factory()->campusDirector($this->balilihan)->create(),
        ] as $user) {
            $this->actingAs($user)->get('/settings')->assertForbidden();
            $this->actingAs($user)->get('/settings/categories')->assertForbidden();
            $this->actingAs($user)->post('/settings/categories', ['name' => 'Sneaky'])->assertForbidden();
            $this->actingAs($user)->patch("/settings/categories/{$this->category->id}", ['name' => 'Sneaky'])->assertForbidden();
            $this->actingAs($user)->patch("/settings/categories/{$this->category->id}/hidden", ['is_hidden' => 1])->assertForbidden();
        }

        $this->assertDatabaseMissing('categories', ['name' => 'Sneaky']);
        $this->assertFalse($this->category->fresh()->is_hidden);

        $this->actingAs($this->president)->get('/settings')->assertOk()->assertSee('Categories');
        $this->actingAs($this->president)->get('/settings/categories')->assertOk()->assertSee('Livelihood');
        $department = $this->baseDepartment();
        $this->get('/settings/departments')->assertOk()->assertSee($department->name);
        $this->get('/settings/campuses')->assertOk()->assertSee('Calape');
        $this->get('/settings/sectors')->assertOk()->assertSee('Farmers');
    }

    public function test_president_adds_renames_and_hides_with_activity_log(): void
    {
        $this->actingAs($this->president);

        $this->post('/settings/categories', ['name' => 'Health'])->assertRedirect('/settings/categories');
        $category = Category::where('name', 'Health')->firstOrFail();

        $this->patch("/settings/categories/{$category->id}", ['name' => 'Health and wellness'])->assertRedirect();
        $this->assertSame('Health and wellness', $category->fresh()->name);

        $this->patch("/settings/categories/{$category->id}/hidden", ['is_hidden' => 1])->assertRedirect();
        $this->assertTrue($category->fresh()->is_hidden);

        $this->post('/settings/sectors', ['name' => 'Fisherfolk']);
        $this->assertTrue(BeneficiarySector::where('name', 'Fisherfolk')->firstOrFail()->is_custom);

        $this->assertEqualsCanonicalizing(
            ['reference_added', 'reference_renamed', 'reference_hidden', 'reference_added'],
            ActivityLog::pluck('action')->all(),
        );
        $this->assertSame($this->president->id, ActivityLog::first()->user_id);
    }

    public function test_names_must_be_unique_within_their_scope(): void
    {
        $this->actingAs($this->president);

        $this->post('/settings/categories', ['name' => 'Livelihood'])->assertSessionHasErrors('name');

        // Barangays: unique per municipality, not across them.
        $this->post('/settings/barangays', ['municipality_id' => $this->municipality->id, 'name' => 'Poblacion'])
            ->assertSessionHasErrors('name');
        $this->post('/settings/barangays', ['municipality_id' => $this->otherMunicipality->id, 'name' => 'Poblacion'])
            ->assertSessionHasNoErrors();
        $this->assertNull(Barangay::where('name', 'Poblacion')->where('municipality_id', $this->otherMunicipality->id)->firstOrFail()->psgc_code);

        // Departments: code and name unique per campus, the same code may exist on another campus.
        $base = $this->baseDepartment();
        $this->post('/settings/departments', ['campus_id' => $this->balilihan->id, 'code' => $base->code, 'name' => 'Something else'])
            ->assertSessionHasErrors('code');
        $this->post('/settings/departments', ['campus_id' => $this->balilihan->id, 'code' => 'NEW', 'name' => $base->name])
            ->assertSessionHasErrors('name');
        $this->post('/settings/departments', ['campus_id' => $this->calape->id, 'code' => $base->code, 'name' => $base->name])
            ->assertSessionHasNoErrors();

        // Renaming to its own name is fine.
        $this->patch("/settings/categories/{$this->category->id}", ['name' => 'Livelihood'])->assertSessionHasNoErrors();
    }

    public function test_department_code_can_be_renamed_and_hidden_items_can_be_shown_again(): void
    {
        $this->actingAs($this->president);
        $department = $this->baseDepartment();

        $this->patch("/settings/departments/{$department->id}", ['code' => 'NEWC', 'name' => $department->name])->assertSessionHasNoErrors();
        $this->assertSame('NEWC', $department->fresh()->code);

        $this->patch("/settings/departments/{$department->id}/hidden", ['is_hidden' => 1]);
        $this->get('/settings/departments')->assertSee('<span class="chip chip-neutral">Hidden</span>', false);
        $this->patch("/settings/departments/{$department->id}/hidden", ['is_hidden' => 0])->assertRedirect();
        $this->assertFalse($department->fresh()->is_hidden);

        $this->assertSame(['reference_renamed', 'reference_hidden', 'reference_shown'], ActivityLog::pluck('action')->all());
    }

    public function test_departments_can_be_hidden_and_campuses_only_renamed(): void
    {
        $this->actingAs($this->president);
        $department = $this->baseDepartment();

        $this->patch("/settings/departments/{$department->id}/hidden", ['is_hidden' => 1]);
        $this->assertTrue($department->fresh()->is_hidden);

        $this->patch("/settings/campuses/{$this->calape->id}", ['name' => 'Calape Main'])->assertRedirect();
        $this->assertSame('Calape Main', $this->calape->fresh()->name);

        $this->post('/settings/campuses', ['name' => 'New Campus'])->assertMethodNotAllowed();
        $this->patch("/settings/campuses/{$this->calape->id}/hidden", ['is_hidden' => 1])->assertNotFound();
        $this->get('/settings/unknown')->assertNotFound();
    }

    public function test_an_action_on_a_later_page_returns_to_that_page_and_filter(): void
    {
        $this->actingAs($this->president);
        $department = $this->baseDepartment();
        $page = route('settings.list', ['type' => 'departments', 'campus_id' => $department->campus_id, 'page' => 2]);

        $this->from($page)->patch(route('settings.hide', ['departments', $department->id]), ['is_hidden' => 1])->assertRedirect($page);
        $this->from($page)->patch(route('settings.update', ['departments', $department->id]), ['code' => 'NEW', 'name' => 'Renamed'])
            ->assertRedirect($page);
        $this->from($page)->post(route('settings.store', 'departments'), ['campus_id' => $department->campus_id, 'code' => 'ZZ', 'name' => 'Zed'])
            ->assertRedirect($page);

        // Another list's address, or another site, is not followed.
        foreach ([route('settings.list', 'categories').'?page=2', 'https://evil.example/settings/departments?page=2'] as $elsewhere) {
            $this->from($elsewhere)->patch(route('settings.hide', ['departments', $department->id]), ['is_hidden' => 0])
                ->assertRedirect(route('settings.list', ['type' => 'departments']));
        }
    }

    public function test_barangay_list_needs_a_municipality_and_is_paginated(): void
    {
        foreach (range(1, 60) as $i) {
            Barangay::create(['psgc_code' => sprintf('07012060%02d', $i), 'municipality_id' => $this->otherMunicipality->id, 'name' => "Brgy {$i}"]);
        }

        $this->actingAs($this->president)->get('/settings/barangays')
            ->assertOk()->assertSee('Choose a municipality')->assertDontSee('Poblacion');

        $this->get("/settings/barangays?municipality_id={$this->otherMunicipality->id}")
            ->assertOk()->assertSee('Brgy 1')->assertDontSee('Poblacion')->assertSee('pagination', false);
        $this->assertCount(10, $this->get("/settings/barangays?municipality_id={$this->otherMunicipality->id}")->viewData('items'));
    }

    public function test_renamed_campus_keeps_its_code_prefix_and_map_colour(): void
    {
        $this->balilihan->update(['code' => 'BAL']);
        $uploader = User::factory()->extensionDirector($this->balilihan)->create();

        $this->actingAs($this->president)->patch("/settings/campuses/{$this->balilihan->id}", ['name' => 'Balilihan North', 'code' => 'HACK'])
            ->assertSessionHasNoErrors();
        $this->assertSame('BAL', $this->balilihan->fresh()->code);

        $service = $this->completeService($this->balilihan, ServiceState::Draft, ['department_id' => $this->baseDepartment()->id]);
        app(PublishService::class)->handle($uploader, $service);
        $this->assertStringStartsWith('BAL-', $service->fresh()->code);

        $pins = app(MapPins::class)->forFilters([]);
        $this->assertSame(config('extrack.campus_colours.BAL'), $pins[0]['colour']);
        $this->assertSame('Balilihan North', $pins[0]['services'][0]['campus']);
    }

    public function test_a_refused_rename_stays_in_its_row_and_not_in_the_add_box(): void
    {
        $other = Category::create(['name' => 'Health']);
        $list = route('settings.list', 'categories');

        $this->actingAs($this->president)->from($list)
            ->patch("/settings/categories/{$other->id}", ['name' => 'Livelihood', 'renaming' => $other->id])->assertRedirect($list);
        $html = $this->get($list)->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/id="name-'.$other->id.'"[^>]*value="Livelihood"/', $html);
        $this->assertMatchesRegularExpression('/id="new-name"[^>]*value=""/', $html);
    }
}
