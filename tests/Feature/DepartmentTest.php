<?php

namespace Tests\Feature;

use App\Enums\ServiceState;
use App\Models\Campus;
use App\Models\Department;
use App\Models\Service;
use App\Models\User;
use App\Services\DashboardStats;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ServiceFixtures;
use Tests\TestCase;

class DepartmentTest extends TestCase
{
    use RefreshDatabase;
    use ServiceFixtures;

    private User $uploader;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        $this->withoutVite();

        $this->setUpReferenceData();
        $this->uploader = User::factory()->extensionDirector($this->balilihan)->create();
    }

    private function department(Campus $campus, string $code, array $attributes = []): Department
    {
        return Department::create($attributes + ['campus_id' => $campus->id, 'code' => $code, 'name' => "College of {$code}"]);
    }

    public function test_seeder_creates_each_campus_departments_and_is_safe_to_rerun(): void
    {
        $this->seed(ReferenceSeeder::class);
        $this->seed(ReferenceSeeder::class);

        $this->assertSame(array_keys(ReferenceSeeder::DEPARTMENTS), array_keys(array_intersect_key(ReferenceSeeder::CAMPUSES, ReferenceSeeder::DEPARTMENTS)));

        foreach (ReferenceSeeder::DEPARTMENTS as $campusName => $departments) {
            $campus = Campus::where('name', $campusName)->firstOrFail();

            $actual = $campus->departments->pluck('name', 'code')->all();
            ksort($actual);
            ksort($departments);

            $this->assertSame($departments, $actual, $campusName);
        }

        $this->assertSame(
            array_sum(array_map('count', ReferenceSeeder::DEPARTMENTS)),
            Department::count(),
        );
    }

    public function test_publishing_requires_a_department(): void
    {
        $this->assertContains('department_id', config('extrack.publish.required'));
        $this->assertNotContains('department_id', config('extrack.draft.required'));

        $this->actingAs($this->uploader)
            ->postJson(route('services.store'), $this->fullPayload(['department_id' => null]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('department_id');

        $this->actingAs($this->uploader)
            ->postJson(route('services.store'), $this->fullPayload(['intent' => 'draft', 'department_id' => null]))
            ->assertOk();

        $this->actingAs($this->uploader)
            ->postJson(route('services.store'), $this->fullPayload())
            ->assertOk();

        $this->assertSame($this->baseDepartment()->id, Service::where('state', ServiceState::Published->value)->firstOrFail()->department_id);
    }

    public function test_department_from_another_campus_is_rejected(): void
    {
        $foreign = $this->department($this->calape, 'FOR');

        $this->actingAs($this->uploader)
            ->postJson(route('services.store'), $this->fullPayload(['intent' => 'draft', 'department_id' => $foreign->id]))
            ->assertStatus(422)
            ->assertJsonPath('errors.department_id.0', 'Choose a department of this campus.');

        $this->actingAs($this->uploader)
            ->postJson(route('services.store'), $this->fullPayload(['intent' => 'draft', 'department_id' => 999999]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('department_id');

        $this->assertSame(0, Service::count());
    }

    public function test_hidden_department_is_not_offered_but_stays_on_its_record(): void
    {
        $hidden = $this->department($this->balilihan, 'OLD', ['is_hidden' => true]);

        $visible = $this->baseDepartment();

        $this->actingAs($this->uploader)->get(route('services.create'))
            ->assertOk()
            ->assertSee($visible->code.' · '.$visible->name)
            ->assertDontSee($hidden->name);

        $this->actingAs($this->uploader)
            ->postJson(route('services.store'), $this->fullPayload(['intent' => 'draft', 'department_id' => $hidden->id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('department_id');

        $service = $this->completeService($this->balilihan, ServiceState::Published, ['department_id' => $hidden->id]);

        $this->actingAs($this->uploader)->get(route('services.edit', $service))
            ->assertOk()
            ->assertSee('OLD · College of OLD (hidden)');

        // Saving the record unchanged keeps the hidden department.
        $this->actingAs($this->uploader)
            ->putJson(route('services.update', $service), $this->fullPayload(['department_id' => $hidden->id, 'report_file' => null]))
            ->assertOk();
        $this->assertSame($hidden->id, $service->fresh()->department_id);

        // Another record cannot newly take it.
        $other = $this->completeService($this->balilihan, ServiceState::Published, ['department_id' => $this->baseDepartment()->id]);
        $this->actingAs($this->uploader)
            ->putJson(route('services.update', $other), $this->fullPayload(['department_id' => $hidden->id, 'report_file' => null]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('department_id');
    }

    public function test_old_record_without_department_shows_unassigned(): void
    {
        $service = $this->completeService($this->balilihan, ServiceState::Published);
        $this->assertNull($service->department_id);

        $this->actingAs($this->uploader)->get(route('services.show', $service))->assertOk()->assertSee('Unassigned');
        $this->actingAs($this->uploader)->get(route('services.index'))->assertOk()->assertSee('Unassigned');
        $this->actingAs($this->uploader)->get(route('exports.service', $service))->assertOk()->assertSee('Unassigned');
        $this->actingAs($this->uploader)->get(route('exports.consolidated'))->assertOk()->assertSee('Unassigned');

        $this->actingAs($this->uploader)->getJson(route('map.data'))->assertOk()
            ->assertJsonPath('data.0.services.0.department', null);
    }

    public function test_repository_and_map_filter_by_department(): void
    {
        $ccis = $this->department($this->balilihan, 'CCIS');
        $ctas = $this->department($this->balilihan, 'CTAS');
        $calapeCte = $this->department($this->calape, 'CTE');
        $this->completeService($this->balilihan, ServiceState::Published, ['title' => 'Alpha class', 'department_id' => $ccis->id]);
        $this->completeService($this->balilihan, ServiceState::Published, ['title' => 'Beta class', 'department_id' => $ctas->id]);
        $this->completeService($this->calape, ServiceState::Published, ['title' => 'Gamma class', 'department_id' => $calapeCte->id]);

        $president = User::factory()->president()->create();
        $this->actingAs($president);

        $this->get(route('services.index', ['department_id' => $ccis->id]))
            ->assertOk()->assertSee('Alpha class')->assertDontSee('Beta class')->assertDontSee('Gamma class');

        // A department of another campus than the chosen one: nothing, not an error.
        $this->get(route('services.index', ['campus_id' => $this->calape->id, 'department_id' => $ccis->id]))
            ->assertOk()->assertDontSee('Alpha class')->assertDontSee('Gamma class');

        $this->get(route('services.index', ['department_id' => 999999]))->assertRedirect(route('services.index'));

        // The dropdown groups departments by campus, without JavaScript.
        $this->get(route('services.index'))->assertOk()
            ->assertSee('Balilihan Campus')->assertSee('CCIS · College of CCIS');

        $titles = fn (array $query) => collect($this->getJson(route('map.data', $query))->assertOk()->json('data'))
            ->pluck('services')->flatten(1)->pluck('title')->unique()->sort()->values()->all();

        $this->assertSame(['Alpha class'], $titles(['department_id' => $ccis->id]));
        $this->assertSame([], $titles(['campus_id' => $this->calape->id, 'department_id' => $ccis->id]));
        $this->assertSame(['CCIS'], collect($this->getJson(route('map.data', ['department_id' => $ccis->id]))->json('data'))
            ->pluck('services')->flatten(1)->pluck('department')->unique()->values()->all());
        $this->getJson(route('map.data', ['department_id' => 999999]))->assertStatus(422);

        $this->get(route('map.index', ['department_id' => $ccis->id]))->assertOk()->assertSee('Balilihan Campus · CCIS');
    }

    public function test_consolidated_export_filters_by_department_and_summarises_departments_for_one_campus(): void
    {
        $ccis = $this->department($this->balilihan, 'CCIS');
        $ctas = $this->department($this->balilihan, 'CTAS');
        $this->completeService($this->balilihan, ServiceState::Published, ['title' => 'Alpha class', 'department_id' => $ccis->id, 'beneficiaries' => 10, 'amount_spent' => '100.00']);
        $this->completeService($this->balilihan, ServiceState::Published, ['title' => 'Alpha two', 'department_id' => $ccis->id, 'beneficiaries' => 5, 'amount_spent' => '50.00']);
        $this->completeService($this->balilihan, ServiceState::Published, ['title' => 'Beta class', 'department_id' => $ctas->id, 'beneficiaries' => 7]);
        $this->completeService($this->balilihan, ServiceState::Published, ['title' => 'Old class', 'beneficiaries' => 3]);

        $this->actingAs(User::factory()->president()->create());

        $this->get(route('exports.consolidated', ['department_id' => $ccis->id]))
            ->assertOk()->assertSee('Department')->assertSee('CCIS · College of CCIS')
            ->assertSee('Alpha class')->assertDontSee('Beta class');

        $whole = $this->get(route('exports.consolidated', ['campus_id' => $this->balilihan->id]))->assertOk()
            ->assertSee('Summary by department')->assertSee('Unassigned');
        $whole->assertSeeInOrder(['Summary by department', 'CCIS', 'CTAS', 'Unassigned']);

        $this->get(route('exports.consolidated'))->assertOk()->assertDontSee('Summary by department');

        $csv = $this->get(route('exports.consolidated.csv', ['campus_id' => $this->balilihan->id]))->assertOk()->getContent();
        $this->assertStringContainsString('"Department","Services","People reached","Amount spent (PHP)"', $csv);
        $this->assertStringContainsString('"CCIS · College of CCIS","2","15","150.00"', $csv);

        $service = Service::where('title', 'Alpha class')->firstOrFail();
        $this->get(route('exports.service', $service))->assertOk()->assertSee('CCIS · College of CCIS');
        $this->get(route('exports.service.csv', $service))->assertOk()->assertSee('"Department","CCIS · College of CCIS"', false);
    }

    public function test_dashboard_breakdown_counts_published_records_of_the_year_per_department(): void
    {
        $ccis = $this->department($this->balilihan, 'CCIS');
        $ctas = $this->department($this->balilihan, 'CTAS');
        $this->department($this->balilihan, 'CCJ');
        $retired = $this->department($this->balilihan, 'OLD', ['is_hidden' => true]);
        $this->department($this->balilihan, 'GONE', ['is_hidden' => true]);
        $elsewhere = $this->department($this->calape, 'CTE');

        $year = ['end_date' => '2026-05-10'];
        $this->completeService($this->balilihan, ServiceState::Published, $year + ['department_id' => $ctas->id, 'beneficiaries' => 10]);
        $this->completeService($this->balilihan, ServiceState::Published, $year + ['department_id' => $ctas->id, 'beneficiaries' => 5]);
        $this->completeService($this->balilihan, ServiceState::Published, $year + ['department_id' => $ccis->id, 'beneficiaries' => 1]);
        $this->completeService($this->balilihan, ServiceState::Published, $year + ['department_id' => $retired->id, 'beneficiaries' => 2]);
        $this->completeService($this->balilihan, ServiceState::Published, $year + ['beneficiaries' => 4]);
        // Not counted: a draft, a deleted record, another year, another campus.
        $this->completeService($this->balilihan, ServiceState::Draft, $year + ['department_id' => $ccis->id]);
        $this->completeService($this->balilihan, ServiceState::Published, $year + ['department_id' => $ccis->id])->delete();
        $this->completeService($this->balilihan, ServiceState::Published, ['end_date' => '2025-05-10', 'department_id' => $ccis->id]);
        $this->completeService($this->calape, ServiceState::Published, $year + ['department_id' => $elsewhere->id]);

        $rows = app(DashboardStats::class)->byDepartment(2026, $this->balilihan);

        // Busiest first, "Unassigned" always last so it never reads like a department.
        $this->assertSame(['CTAS', 'CCIS', 'OLD', 'CCJ', 'Unassigned'], array_column($rows, 'code'));
        $this->assertSame([2, 1, 1, 0, 1], array_column($rows, 'services'));
        $this->assertSame([15, 1, 2, 0, 4], array_column($rows, 'reached'));
        $this->assertNull($rows[4]['id']);
        $this->assertSame($ctas->id, $rows[0]['id']);

        $this->actingAs($this->uploader)->get(route('dashboard', ['year' => 2026]))
            ->assertOk()->assertSee('By department')->assertSee('CTAS')->assertDontSee('GONE')
            // Departments with no services share one quiet line after the busy rows and "Unassigned".
            ->assertSeeInOrder(['CTAS', 'CCIS', 'OLD', 'Unassigned', 'No services in 2026', 'CCJ'])
            ->assertSee(e(route('services.index', ['campus_id' => $this->balilihan->id, 'department_id' => $ctas->id, 'year' => 2026])), false)
            ->assertSee(e(route('services.index', ['campus_id' => $this->balilihan->id, 'year' => 2026])), false);
    }

    public function test_president_dashboard_picks_campus_for_the_breakdown(): void
    {
        $this->department($this->balilihan, 'CCIS');
        $this->department($this->calape, 'CTE');
        $president = User::factory()->president()->create();

        // Default: the first campus by name (Balilihan).
        $this->actingAs($president)->get(route('dashboard', ['year' => 2026]))
            ->assertOk()->assertSee('By department')->assertSee('CCIS')->assertDontSee('CTE');

        $this->actingAs($president)->get(route('dashboard', ['year' => 2026, 'dept_campus' => $this->calape->id]))
            ->assertOk()->assertSee('CTE')->assertDontSee('CCIS');

        // A bad value falls back to the default.
        $this->actingAs($president)->get(route('dashboard', ['dept_campus' => 'nonsense']))
            ->assertOk()->assertSee('CCIS');
    }
}
