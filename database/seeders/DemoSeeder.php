<?php

namespace Database\Seeders;

use App\Enums\CopyType;
use App\Enums\DocumentKind;
use App\Enums\Role;
use App\Enums\ServiceState;
use App\Models\Barangay;
use App\Models\BeneficiarySector;
use App\Models\Campus;
use App\Models\Category;
use App\Models\Department;
use App\Models\Municipality;
use App\Models\SchoolYear;
use App\Models\Service;
use App\Models\Target;
use App\Models\User;
use App\Services\ServiceCodeAssigner;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Sample accounts and records so every screen has something to show. Needs ReferenceSeeder and BoholPlacesSeeder first.
 *
 * It writes no notifications and no activity log rows, so those fill up from real use. Records that already exist
 * (same campus and title) and targets already set are left alone, so running it again adds nothing. Files go on the
 * private `local` disk, under random names, exactly as AttachDocument stores uploads; nothing is ever deleted.
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'password';

    /** Names come from the defense prototype's people. Sir Marc is the Extension Director of Balilihan. */
    private const BALILIHAN_EXTENSION_DIRECTOR = 'Sir Marc Olaguir';

    private const BALILIHAN_DIRECTOR = 'Mrs. Marietta Macalolot';

    private const PRESIDENT = 'Mr. Anthony M. Penaso';

    /**
     * Each campus's share of the university target, by the day the school year starts. The university target is their
     * sum. They are sized against the demo records, so some campuses meet or keep pace with theirs and some do not.
     */
    private const CAMPUS_TARGETS = [
        '2025-08-04' => ['Main' => 3, 'Balilihan' => 2, 'Bilar' => 2, 'Calape' => 1, 'Candijay' => 1, 'Clarin' => 1],
        '2026-08-11' => ['Main' => 8, 'Balilihan' => 6, 'Bilar' => 4, 'Calape' => 4, 'Candijay' => 3, 'Clarin' => 2],
    ];

    /** The school year whose campus shares are also divided among departments. */
    private const DIVIDED_YEAR = '2026-08-11';

    public function run(ServiceCodeAssigner $codes): void
    {
        [$directors, $uploaders] = $this->users();
        $services = require __DIR__.'/data/demo_services.php';

        // Oldest first, so each campus's codes run in date order.
        usort($services, fn (array $a, array $b) => [$a['state'] === 'draft', $a['start_date']] <=> [$b['state'] === 'draft', $b['start_date']]);

        foreach ($services as $row) {
            $campus = Campus::where('name', $row['campus'])->firstOrFail();

            if (Service::withoutGlobalScopes()->where('campus_id', $campus->id)->where('title', $row['title'])->exists()) {
                continue;
            }

            // The encoder is the uploader of the record's department; a campus without one falls back to its Extension Director.
            $encoder = $uploaders[$campus->name][$row['department']] ?? $directors[$campus->name];

            $this->createService($row, $campus, $encoder, $codes);
        }

        $this->targets($directors);
    }

    /**
     * Written with the models, not the Actions, so nobody is logged or notified. A school year starting in the same
     * calendar year is reused (there can be only one), and numbers someone has already set are never added to.
     *
     * @param  array<string, User>  $directors
     */
    private function targets(array $directors): void
    {
        $president = User::where('role', Role::President->value)->where('is_active', true)->value('id');
        $campuses = Campus::orderBy('id')->get();

        foreach (self::CAMPUS_TARGETS as $startsOn => $shares) {
            // All or nothing: a half-written year would look already set to the next run.
            DB::transaction(function () use ($startsOn, $shares, $president, $campuses, $directors) {
                $year = SchoolYear::whereYear('starts_on', Carbon::parse($startsOn)->year)->first()
                    ?? SchoolYear::create(['starts_on' => $startsOn]);

                if (! $year->targets()->whereNull('department_id')->exists()) {
                    $this->target($year, null, null, array_sum($shares), $president);

                    foreach ($campuses->whereIn('name', array_keys($shares)) as $campus) {
                        $this->target($year, $campus, null, $shares[$campus->name], $president);
                    }
                }

                if ($startsOn === self::DIVIDED_YEAR) {
                    foreach ($campuses as $campus) {
                        $this->divide($year, $campus, $directors[$campus->name]);
                    }
                }
            });
        }
    }

    /** Splits the campus's share evenly among its visible departments, the remainder going to the first ones by code. */
    private function divide(SchoolYear $year, Campus $campus, User $director): void
    {
        $rows = $year->targets()->where('campus_id', $campus->id);
        $share = (clone $rows)->whereNull('department_id')->value('services_target');
        $departments = Department::where('campus_id', $campus->id)->where('is_hidden', false)->orderBy('code')->get();

        if ($share === null || $departments->isEmpty() || $rows->whereNotNull('department_id')->exists()) {
            return;
        }

        foreach ($departments->values() as $i => $department) {
            $number = intdiv($share, $departments->count()) + ($i < $share % $departments->count() ? 1 : 0);
            $this->target($year, $campus, $department, $number, $director->id);
        }
    }

    private function target(SchoolYear $year, ?Campus $campus, ?Department $department, int $number, ?int $setBy): void
    {
        Target::create([
            'school_year_id' => $year->id,
            'campus_id' => $campus?->id,
            'department_id' => $department?->id,
            'services_target' => $number,
            'set_by' => $setBy,
        ]);
    }

    /**
     * Every campus gets an Extension Director. Every department of Balilihan gets a Department Uploader, and so does
     * each department of another campus that has demo records (or its first department, so no campus is left without).
     *
     * @return array{0: array<string, User>, 1: array<string, array<string, User>>} The Extension Director of each campus
     *                                                                              by campus name, and the Department Uploaders by campus name, then department code.
     */
    private function users(): array
    {
        // There is only ever one active President, so no demo President when a real one already holds the office.
        if (! User::where('role', Role::President->value)->where('is_active', true)->exists()) {
            $this->user('president@extrack.test', self::PRESIDENT, Role::President, null);
        }

        $balilihan = Campus::where('name', 'Balilihan')->firstOrFail();
        $this->user('cd.balilihan@extrack.test', self::BALILIHAN_DIRECTOR, Role::CampusDirector, $balilihan);

        $withRecords = collect(require __DIR__.'/data/demo_services.php')->groupBy('campus')->map(fn ($rows) => $rows->pluck('department')->unique()->all());

        $directors = [];
        $uploaders = [];
        foreach (Campus::orderBy('id')->get() as $campus) {
            $slug = strtolower($campus->name);
            $name = $campus->name === 'Balilihan' ? self::BALILIHAN_EXTENSION_DIRECTOR : "Extension Director of {$campus->name} Campus";
            $directors[$campus->name] = $this->user("extension.{$slug}@extrack.test", $name, Role::ExtensionDirector, $campus);

            $departments = Department::where('campus_id', $campus->id)->where('is_hidden', false)->orderBy('code')->get();
            $wanted = $campus->name === 'Balilihan' ? $departments : $departments->whereIn('code', $withRecords->get($campus->name, []));

            foreach ($wanted->isEmpty() ? $departments->take(1) : $wanted as $department) {
                $uploaders[$campus->name][$department->code] = $this->user(
                    'uploader.'.$slug.'.'.strtolower($department->code).'@extrack.test',
                    "{$department->code} Uploader, {$campus->name}",
                    Role::DepartmentUploader,
                    $campus,
                    $department,
                );
            }
        }

        return [$directors, $uploaders];
    }

    private function user(string $email, string $name, Role $role, ?Campus $campus, ?Department $department = null): User
    {
        // Existing accounts are never changed, so a re-seed cannot reactivate someone or reset a password.
        return User::firstOrCreate(['email' => $email], [
            'name' => $name,
            'password' => self::PASSWORD,
            'role' => $role,
            'campus_id' => $campus?->id,
            'department_id' => $department?->id,
            'is_active' => true,
            'auth_provider' => 'local',
        ]);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function createService(array $row, Campus $campus, User $uploader, ServiceCodeAssigner $codes): void
    {
        $municipality = Municipality::where('name', $row['municipality'])->firstOrFail();
        $published = $row['state'] === 'published';
        $end = Carbon::parse($row['end_date']);

        DB::transaction(function () use ($row, $campus, $uploader, $codes, $municipality, $published, $end) {
            $service = Service::create([
                'campus_id' => $campus->id,
                'title' => $row['title'],
                'description' => $row['description'],
                'category_id' => Category::where('name', $row['category'])->where('is_hidden', false)->firstOrFail()->id,
                'department_id' => Department::where('campus_id', $campus->id)->where('code', $row['department'])->where('is_hidden', false)->firstOrFail()->id,
                'municipality_id' => $municipality->id,
                'start_date' => $row['start_date'],
                'end_date' => $row['end_date'],
                'beneficiaries' => $row['beneficiaries'],
                'partners' => $row['partners'] !== '' ? $row['partners'] : null,
                'amount_spent' => $row['amount_spent'],
                'narrative' => $row['narrative'],
                'state' => $published ? ServiceState::Published : ServiceState::Draft,
                'encoded_by' => $uploader->id,
                'published_by' => $published ? $uploader->id : null,
                'published_at' => $published ? min($end->copy()->addDays(3)->setTime(10, 0), now()) : null,
            ]);

            $service->barangays()->sync(
                Barangay::where('municipality_id', $municipality->id)->whereIn('name', $row['barangays'])->pluck('id')->all()
            );
            $service->sectors()->sync(
                BeneficiarySector::where('is_hidden', false)->whereIn('name', $row['sectors'])->pluck('id')->all()
            );

            $this->attach($service, $uploader, DocumentKind::AccomplishmentReport, CopyType::from($row['copy']), $row['report'], 'application/pdf', $this->pdf($row['title']));

            foreach ($row['photos'] as $i => $caption) {
                $this->attach($service, $uploader, DocumentKind::Photo, CopyType::Soft, Str::slug($caption, '_').'.png', 'image/png', $this->photo($caption, $i + Str::length($row['title'])));
            }

            if ($published) {
                $codes->assign($service, $service->start_date->year);
            }
        });
    }

    private function attach(Service $service, User $by, DocumentKind $kind, CopyType $copy, string $originalName, string $mime, string $bytes): void
    {
        $path = "documents/{$service->id}/".Str::random(40).'.'.strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if (! Storage::disk('local')->put($path, $bytes)) {
            throw new \RuntimeException("Could not store [{$originalName}] on the [local] disk.");
        }

        $service->documents()->create([
            'kind' => $kind,
            'copy_type' => $copy,
            'original_name' => $originalName,
            'path' => $path,
            'mime' => $mime,
            'size' => strlen($bytes),
            'uploaded_by' => $by->id,
        ]);
    }

    /** A one-page placeholder report, written by hand as a minimal PDF. */
    private function pdf(string $title): string
    {
        $escape = fn (string $s) => str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], preg_replace('/[^\x20-\x7E]/', '', $s));
        $content = "BT /F1 20 Tf 72 740 Td (Accomplishment report) Tj ET\n"
            .'BT /F1 14 Tf 72 700 Td ('.$escape($title).") Tj ET\n"
            .'BT /F1 11 Tf 72 660 Td (Sample document. This placeholder was generated for the EXTRACK demo.) Tj ET';

        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($content)."  >>\nstream\n{$content}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$object}\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf.'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    /** A plain coloured PNG labelled with the caption and "Sample photo". */
    private function photo(string $caption, int $seed): string
    {
        $width = 800;
        $height = 600;
        $image = imagecreatetruecolor($width, $height);

        // A vertical gradient between two muted colours picked from the seed.
        [$r, $g, $b] = [[96, 140, 120], [100, 130, 170], [170, 130, 90], [140, 110, 160], [90, 150, 160]][$seed % 5];
        for ($y = 0; $y < $height; $y++) {
            $k = $y / $height;
            imagefilledrectangle($image, 0, $y, $width, $y, imagecolorallocate($image, (int) ($r + 60 * (1 - $k)), (int) ($g + 60 * (1 - $k)), (int) ($b + 60 * (1 - $k))));
        }

        $white = imagecolorallocate($image, 255, 255, 255);
        imagerectangle($image, 300, 190, 500, 330, $white);
        imageellipse($image, 400, 260, 76, 76, $white);

        $this->centred($image, 5, preg_replace('/[^\x20-\x7E]/', '', $caption), 380, $white);
        $this->centred($image, 4, 'Sample photo', 420, $white);

        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();

        return $png;
    }

    private function centred(\GdImage $image, int $font, string $text, int $y, int $colour): void
    {
        $x = (int) ((imagesx($image) - imagefontwidth($font) * strlen($text)) / 2);
        imagestring($image, $font, max(0, $x), $y, $text, $colour);
    }
}
