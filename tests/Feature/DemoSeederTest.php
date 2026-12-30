<?php

namespace Tests\Feature;

use App\Actions\Users\HandOverPresidency;
use App\Enums\DocumentKind;
use App\Enums\Role;
use App\Enums\ServiceState;
use App\Models\ActivityLog;
use App\Models\Campus;
use App\Models\Department;
use App\Models\Document;
use App\Models\SchoolYear;
use App\Models\Service;
use App\Models\Target;
use App\Models\User;
use Database\Seeders\BoholPlacesSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    private function seedDemo(): void
    {
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->seed(DemoSeeder::class);
    }

    public function test_demo_seed_creates_publishable_records(): void
    {
        $this->seedDemo();

        $published = Service::withoutGlobalScopes()->where('state', ServiceState::Published->value)->get();
        $this->assertGreaterThanOrEqual(14, $published->count());
        $this->assertSame(2, Service::withoutGlobalScopes()->where('state', ServiceState::Draft->value)->count());

        foreach ($published as $service) {
            $data = [
                'title' => $service->title,
                'category_id' => $service->category_id,
                'department_id' => $service->department_id,
                'municipality_id' => $service->municipality_id,
                'barangay_ids' => $service->barangays()->pluck('barangays.id')->all(),
                'start_date' => $service->start_date?->toDateString(),
                'end_date' => $service->end_date?->toDateString(),
                'beneficiaries' => $service->beneficiaries,
                'sector_ids' => $service->sectors()->pluck('beneficiary_sectors.id')->all(),
                'narrative' => $service->narrative,
                'report_file' => $service->reportDocument()->exists() ? true : null,
            ];
            $rules = [];
            foreach ((array) config('extrack.publish.required') as $field) {
                $rules[$field] = in_array($field, ['barangay_ids', 'sector_ids'], true) ? ['required', 'array', 'min:1'] : ['required'];
            }

            $this->assertTrue(Validator::make($data, $rules)->passes(), "{$service->title} is incomplete");
            $this->assertMatchesRegularExpression('/^[A-Z]+-\d{4}-\d{3}$/', $service->code);
            $this->assertSame($service->campus_id, $service->department->campus_id);
            $this->assertSame($service->municipality_id, $service->barangays()->first()->municipality_id);
            $this->assertSame($service->start_date->year.'', substr($service->code, strpos($service->code, '-') + 1, 4));
        }

        $this->assertSame($published->count(), $published->pluck('code')->unique()->count());

        // A record is encoded and published by the uploader of its department, else by its campus's Extension Director.
        foreach (Service::withoutGlobalScopes()->with(['encoder', 'department'])->get() as $service) {
            $uploader = User::where('role', Role::DepartmentUploader->value)->where('department_id', $service->department_id)->first();
            $this->assertSame($uploader?->id ?? User::where('role', Role::ExtensionDirector->value)->where('campus_id', $service->campus_id)->value('id'), $service->encoded_by);
            $this->assertSame($service->state === ServiceState::Published ? $service->encoded_by : null, $service->published_by);
        }
        $this->assertSame(0, ActivityLog::count());
        $this->assertSame(0, DB::table('notifications')->count());
    }

    public function test_every_role_has_a_demo_user(): void
    {
        $this->seedDemo();

        $this->assertSame(1, User::where('role', Role::President->value)->where('is_active', true)->count());
        $this->assertTrue(User::where('email', 'president@extrack.test')->exists());
        $this->assertTrue(User::where('email', 'cd.balilihan@extrack.test')->where('role', Role::CampusDirector->value)->exists());

        foreach (Campus::all() as $campus) {
            $director = User::where('email', 'extension.'.strtolower($campus->name).'@extrack.test')->first();
            $this->assertNotNull($director, "{$campus->name} has no Extension Director");
            $this->assertSame(Role::ExtensionDirector, $director->role);
            $this->assertSame($campus->id, $director->campus_id);
            $this->assertNull($director->department_id);

            $uploaders = User::where('role', Role::DepartmentUploader->value)->where('campus_id', $campus->id)->get();
            $this->assertGreaterThanOrEqual(1, $uploaders->count(), "{$campus->name} has no Department Uploader");
            foreach ($uploaders as $uploader) {
                $this->assertSame($campus->id, $uploader->department->campus_id);
                $this->assertSame('uploader.'.strtolower($campus->name).'.'.strtolower($uploader->department->code).'@extrack.test', $uploader->email);
            }
        }

        // Balilihan has one uploader for each of its departments, and Sir Marc is its Extension Director.
        $this->assertSame(3, User::where('role', Role::DepartmentUploader->value)->where('campus_id', Campus::where('name', 'Balilihan')->value('id'))->count());
        $this->assertSame('Sir Marc Olaguir', User::where('email', 'extension.balilihan@extrack.test')->value('name'));
        $this->assertSame('CCIS Uploader, Balilihan', User::where('email', 'uploader.balilihan.ccis@extrack.test')->value('name'));
        $this->assertFalse(User::where('email', 'uploader.balilihan@extrack.test')->exists());

        $this->assertTrue(Hash::check('password', User::where('email', 'president@extrack.test')->value('password')));
    }

    public function test_files_exist_on_disk(): void
    {
        $this->seedDemo();

        $services = Service::withoutGlobalScopes()->get();
        foreach ($services as $service) {
            $this->assertSame(1, $service->documents()->where('kind', DocumentKind::AccomplishmentReport->value)->count());
            $photos = $service->photos()->count();
            $this->assertLessThanOrEqual(3, $photos);
        }
        $this->assertGreaterThanOrEqual(1, Document::where('kind', DocumentKind::Photo->value)->count());

        foreach (Document::all() as $document) {
            $this->assertStringStartsWith("documents/{$document->service_id}/", $document->path);
            Storage::disk('local')->assertExists($document->path);
            $this->assertSame(Storage::disk('local')->size($document->path), $document->size);
            $this->assertNotSame($document->original_name, basename($document->path));
        }

        $report = Service::withoutGlobalScopes()->first()->reportDocument;
        $this->assertSame('application/pdf', $report->mime);
        $this->assertStringStartsWith('%PDF-', Storage::disk('local')->get($report->path));
        $photo = Document::where('kind', DocumentKind::Photo->value)->first();
        $this->assertSame('image/png', $photo->mime);
    }

    public function test_demo_seed_sets_two_school_years_with_targets_that_add_up(): void
    {
        $this->seedDemo();

        $years = SchoolYear::orderBy('starts_on')->get();
        $this->assertSame(['2025-08-04', '2026-08-11'], $years->map(fn (SchoolYear $y) => $y->starts_on->toDateString())->all());

        foreach ($years as $year) {
            $shares = $year->targets()->whereNotNull('campus_id')->whereNull('department_id')->get();
            $this->assertEqualsCanonicalizing(Campus::pluck('id')->all(), $shares->pluck('campus_id')->all());

            $university = $year->targets()->whereNull('campus_id')->whereNull('department_id')->get();
            $this->assertCount(1, $university);
            $this->assertSame((int) $shares->sum('services_target'), $university->first()->services_target);
        }

        $current = $years->last();
        foreach (Campus::all() as $campus) {
            $rows = $current->targets()->where('campus_id', $campus->id)->get();
            $departments = $rows->whereNotNull('department_id');

            $this->assertEqualsCanonicalizing(
                Department::where('campus_id', $campus->id)->where('is_hidden', false)->pluck('id')->all(),
                $departments->pluck('department_id')->all(),
                $campus->name,
            );
            $this->assertSame($rows->firstWhere('department_id', null)->services_target, (int) $departments->sum('services_target'), $campus->name);
        }

        $this->assertSame(0, ActivityLog::count());
        $this->assertSame(0, DB::table('notifications')->count());
    }

    public function test_a_hidden_department_gets_no_target_and_the_rest_add_up(): void
    {
        Storage::fake('local');
        $this->seed([ReferenceSeeder::class, BoholPlacesSeeder::class]);
        $main = Campus::where('name', 'Main')->firstOrFail();
        // COT has no demo records, so hiding it does not stop any record from seeding.
        $hidden = Department::where('campus_id', $main->id)->where('code', 'COT')->firstOrFail();
        $hidden->forceFill(['is_hidden' => true])->save();

        $this->seed(DemoSeeder::class);

        $year = SchoolYear::whereDate('starts_on', '2026-08-11')->firstOrFail();
        $rows = $year->targets()->where('campus_id', $main->id)->get();
        $departments = $rows->whereNotNull('department_id');

        $this->assertFalse($departments->contains('department_id', $hidden->id));
        $this->assertCount(4, $departments);
        $this->assertSame($rows->firstWhere('department_id', null)->services_target, (int) $departments->sum('services_target'));
    }

    public function test_reseeding_leaves_school_years_and_targets_alone(): void
    {
        $this->seedDemo();
        Target::whereNull('campus_id')->firstOrFail()->update(['services_target' => 99]);
        $snapshot = fn () => [
            SchoolYear::orderBy('id')->pluck('id')->all(),
            Target::orderBy('id')->get(['id', 'services_target'])->toArray(),
        ];
        $before = $snapshot();
        $this->assertNotEmpty($before[1]);

        $this->seed(DemoSeeder::class);

        $this->assertSame($before, $snapshot());
    }

    public function test_reseeding_reuses_a_school_year_that_starts_on_another_day(): void
    {
        Storage::fake('local');
        $this->seed([ReferenceSeeder::class, BoholPlacesSeeder::class]);
        SchoolYear::create(['starts_on' => '2026-08-03']);

        $this->seed(DemoSeeder::class);

        $this->assertSame(['2025-08-04', '2026-08-03'], SchoolYear::orderBy('starts_on')->get()->map(fn (SchoolYear $y) => $y->starts_on->toDateString())->all());

        $reused = SchoolYear::whereDate('starts_on', '2026-08-03')->firstOrFail();
        $this->assertSame(1, $reused->targets()->whereNull('campus_id')->count());
        $this->assertSame(Campus::count(), $reused->targets()->whereNotNull('campus_id')->whereNull('department_id')->count());
        $this->assertSame(
            Department::where('is_hidden', false)->count(),
            $reused->targets()->whereNotNull('department_id')->count(),
        );
    }

    public function test_seeding_twice_adds_nothing(): void
    {
        $this->seedDemo();
        $counts = [Service::withoutGlobalScopes()->count(), Document::count(), User::count()];

        $this->seed(DemoSeeder::class);

        $this->assertSame($counts, [Service::withoutGlobalScopes()->count(), Document::count(), User::count()]);
    }

    public function test_reseeding_after_a_handover_keeps_one_president(): void
    {
        $this->seedDemo();
        app(HandOverPresidency::class)->handle('real.president@bisu.test', 'Real President');

        $this->seed(DemoSeeder::class);

        $this->assertSame(1, User::where('role', Role::President->value)->where('is_active', true)->count());
        $this->assertFalse(User::where('email', 'president@extrack.test')->value('is_active'));
        $this->assertTrue(User::where('email', 'real.president@bisu.test')->exists());
    }

    public function test_no_demo_president_is_made_when_a_real_one_exists(): void
    {
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        User::factory()->create(['role' => Role::President, 'campus_id' => null, 'email' => 'real@bisu.test']);

        $this->seed(DemoSeeder::class);

        $this->assertFalse(User::where('email', 'president@extrack.test')->exists());
    }
}
