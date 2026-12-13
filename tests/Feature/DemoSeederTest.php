<?php

namespace Tests\Feature;

use App\Actions\Users\HandOverPresidency;
use App\Enums\DocumentKind;
use App\Enums\Role;
use App\Enums\ServiceState;
use App\Models\ActivityLog;
use App\Models\Campus;
use App\Models\Document;
use App\Models\Service;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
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
            $uploader = User::where('email', 'uploader.'.strtolower($campus->name).'@extrack.test')->first();
            $this->assertNotNull($uploader, "{$campus->name} has no uploader");
            $this->assertSame(Role::CampusUploader, $uploader->role);
            $this->assertSame($campus->id, $uploader->campus_id);
        }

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
