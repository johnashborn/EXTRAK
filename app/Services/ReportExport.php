<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Barangay;
use App\Models\BeneficiarySector;
use App\Models\Campus;
use App\Models\Category;
use App\Models\Department;
use App\Models\Municipality;
use App\Models\SchoolYear;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * The rows behind both report layouts: the print pages read them, and so does the CSV, so the two always agree.
 * Reports show exact figures (never 1.2K) and a missing amount counts as 0 in totals.
 */
class ReportExport
{
    /** Photos shown on a per-service report; the rest are counted. */
    public const MAX_PHOTOS = 6;

    /**
     * @param  array<string, mixed>  $filters  already validated repository filters
     * @return array<string, mixed>
     */
    public function consolidated(array $filters, User $preparedBy): array
    {
        $services = app(RepositoryQuery::class)
            ->apply(Service::query(), $filters)
            ->with(['campus', 'department', 'category', 'municipality', 'barangays', 'sectors'])
            ->get();

        $campus = filled($filters['campus_id'] ?? null) ? Campus::find((int) $filters['campus_id']) : null;
        $rows = $services->map(fn (Service $s) => $this->row($s))->all();
        $period = $this->period($filters, $services);
        $scope = filled($filters['campus_id'] ?? null) ? ($campus ? $campus->name.' Campus' : 'Unknown campus') : 'All campuses';

        $totalCents = array_sum(array_map(fn (array $r) => $r['cents'] ?? 0, $rows));
        $totals = [
            'services' => count($rows),
            'reached' => array_sum(array_column($rows, 'reached')),
            'barangays' => $services->flatMap(fn (Service $s) => $s->barangays->pluck('id'))->unique()->count(),
            'spent' => $totalCents / 100,
        ];

        $generated = now()->format('F j, Y');
        $meta = [['Reporting period', $period], ['Campus', $scope]];
        if (filled($filters['department_id'] ?? null)) {
            $meta[] = ['Department', Department::find((int) $filters['department_id'])?->label() ?? 'Unknown department'];
        }
        $meta[] = ['Category', $this->name(Category::class, $filters['category_id'] ?? null, 'All categories')];
        if (filled($filters['municipality_id'] ?? null)) {
            $meta[] = ['Municipality', $this->name(Municipality::class, $filters['municipality_id'], 'Unknown municipality')];
        }
        if (filled($filters['barangay_id'] ?? null)) {
            $meta[] = ['Barangay', Barangay::with('municipality')->find((int) $filters['barangay_id'])?->label() ?? 'Unknown barangay'];
        }
        if (filled($filters['sector_id'] ?? null)) {
            $meta[] = ['Beneficiary sector', $this->name(BeneficiarySector::class, $filters['sector_id'], 'Unknown sector')];
        }
        if (($search = trim((string) ($filters['q'] ?? ''))) !== '') {
            $meta[] = ['Search', $search];
        }
        $meta[] = ['Date generated', $generated];

        $byCampus = $this->tally($rows, 'campus');
        $byCategory = $this->tally($rows, 'category');
        // Departments belong to one campus, so they are only summarised when the report covers a single campus.
        $byDepartment = filled($filters['campus_id'] ?? null) ? $this->tally($rows, 'department', 'Unassigned') : null;

        return [
            'filename' => $this->fileName('EXTRACK Consolidated Report '.$scope.' '.$period),
            'scope' => $scope,
            'period' => $period,
            'meta' => $meta,
            'generated' => $generated,
            'totals' => $totals,
            'showCampus' => ! filled($filters['campus_id'] ?? null),
            'byCampus' => $byCampus,
            'byCategory' => $byCategory,
            'byDepartment' => $byDepartment,
            'rows' => $rows,
            'signers' => $this->consolidatedSigners($preparedBy, filled($filters['campus_id'] ?? null) ? $campus : null),
            'csv' => $this->consolidatedCsv($scope, $meta, $totals, $byCampus, $byCategory, $byDepartment, $rows),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function service(Service $service): array
    {
        $service->load(['campus', 'department', 'category', 'municipality', 'barangays', 'sectors', 'publisher']);
        $photos = $service->photos()->orderBy('id')->get();
        $row = $this->row($service);
        $generated = now()->format('F j, Y');
        $partners = filled($service->partners) ? $service->partners : null;
        $sectors = $service->sectors->pluck('name')->sort()->implode(', ');

        $meta = [
            ['Reference code', $service->code ?? 'Not assigned'],
            ['Campus', $service->campus->name.' Campus'],
            ['Department', $row['department']],
            ['Category', $service->category?->name ?? 'Not stated'],
            ['Location', $row['place']],
            ['Dates', $this->dates($row)],
            ['People reached', $service->beneficiaries !== null ? number_format($service->beneficiaries) : 'Not stated'],
            ['Amount spent', $row['cents'] !== null ? 'PHP '.$this->money($row['cents']) : 'Not stated'],
            ['Sectors served', $sectors !== '' ? $sectors : 'Not stated'],
            ['Partners', $partners ?? 'None stated'],
            ['Date generated', $generated],
        ];

        $campusName = $service->campus->name.' Campus';
        $director = $this->activeUser(Role::CampusDirector, $service->campus_id);
        $signers = [$this->signer('Prepared by', $service->publisher, Role::ExtensionDirector, $campusName)];
        // Nobody signs twice: skip Noted by when the director is also the person who prepared it.
        if ($director === null || $director->id !== $service->publisher?->id) {
            $signers[] = $this->signer('Noted by', $director, Role::CampusDirector, $campusName);
        }
        $signers[] = $this->signer('Approved by', $this->activeUser(Role::President), Role::President);

        $photoRows = $photos->take(self::MAX_PHOTOS)->map(fn ($p) => ['id' => $p->id, 'name' => $p->original_name])->all();
        $more = max(0, $photos->count() - self::MAX_PHOTOS);

        // The CSV leaves out empty sections, and a missing number is an empty cell in its one numeric row.
        $csvMeta = array_values(array_filter($meta, fn (array $m) => ! in_array($m[0], ['People reached', 'Amount spent'], true)));
        $csv = [
            ['Bohol Island State University'], [$campusName.' - Extension Services'], ['Accomplishment Report'], [],
            ['Title', $service->title],
            ...$csvMeta,
            ['People reached', $service->beneficiaries ?? ''],
            ['Amount spent (PHP)', $row['cents'] !== null ? $this->plain($row['cents']) : ''],
            [],
        ];
        if (filled($service->description)) {
            $csv[] = ['Description', $service->description];
        }
        if (filled($service->narrative)) {
            $csv[] = ['What was done', $service->narrative];
        }
        if ($photoRows !== []) {
            $csv[] = ['Photos', implode('; ', array_column($photoRows, 'name')).($more ? '; and '.$more.' more' : '')];
        }
        $csv[] = [];
        foreach ($signers as $signer) {
            $csv[] = [$signer['label'], $signer['name'], $signer['title'] ?? ''];
        }

        return [
            'filename' => $this->fileName('EXTRACK Accomplishment Report '.($service->code ?? 'Record '.$service->id)),
            'title' => $service->title,
            'campus' => $campusName,
            'meta' => $meta,
            'description' => filled($service->description) ? $service->description : null,
            'narrative' => filled($service->narrative) ? $service->narrative : null,
            'photos' => $photoRows,
            'morePhotos' => $more,
            'signers' => $signers,
            'generated' => $generated,
            'csv' => $csv,
        ];
    }

    /**
     * A UTF-8 byte order mark so Excel reads the peso sign and ñ, CRLF line ends, every cell quoted, and
     * a leading quote on any text cell Excel would otherwise run as a formula.
     *
     * @param  array<int, array<int, mixed>>  $rows
     */
    public function toCsv(array $rows): string
    {
        $cell = function (mixed $value): string {
            $text = (string) ($value ?? '');
            if (is_string($value) && preg_match('/^[=+\-@\t\r]/', $text)) {
                $text = "'".$text;
            }

            return '"'.str_replace('"', '""', $text).'"';
        };

        return "\xEF\xBB\xBF".implode("\r\n", array_map(fn (array $line) => implode(',', array_map($cell, $line)), $rows));
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Service $s): array
    {
        $barangays = $s->barangays->pluck('name')->sort()->implode(', ');
        $place = implode(', ', array_filter([$barangays, $s->municipality?->name])) ?: 'Not stated';
        $cents = $s->amount_spent !== null ? (int) round((float) $s->amount_spent * 100) : null;

        return [
            'id' => $s->id,
            'code' => $s->code ?? '',
            'title' => $s->title,
            'campus' => $s->campus->name,
            'department' => $s->department?->label() ?? 'Unassigned',
            'departmentCode' => $s->department?->code ?? 'Unassigned',
            'category' => $s->category?->name ?? 'No category',
            'place' => $place,
            'start' => $s->start_date?->format('Y-m-d') ?? '',
            'end' => $s->end_date?->format('Y-m-d') ?? '',
            'startLabel' => $s->start_date?->format('M j, Y'),
            'endLabel' => $s->end_date?->format('M j, Y'),
            'reached' => (int) $s->beneficiaries,
            'cents' => $cents,
            'sectors' => $s->sectors->pluck('name')->sort()->implode(', '),
            'partners' => (string) $s->partners,
            'narrative' => (string) $s->narrative,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function tally(array $rows, string $key, ?string $last = null): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $g = &$groups[$row[$key]];
            $g ??= ['name' => $row[$key], 'services' => 0, 'reached' => 0, 'cents' => 0];
            $g['services']++;
            $g['reached'] += $row['reached'];
            $g['cents'] += $row['cents'] ?? 0;
            unset($g);
        }
        $groups = array_values($groups);
        // A group named $last ("Unassigned") always comes after the named ones.
        usort($groups, fn (array $a, array $b) => [$a['name'] === $last, strtolower($a['name'])] <=> [$b['name'] === $last, strtolower($b['name'])]);

        return array_map(fn (array $g) => $g + ['spent' => $g['cents'] / 100], $groups);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  Collection<int, Service>  $services
     */
    private function period(array $filters, Collection $services): string
    {
        if (filled($filters['month'] ?? null)) {
            return CarbonImmutable::createFromFormat('!Y-m', $filters['month'])->format('M Y');
        }

        if (filled($filters['school_year'] ?? null)) {
            return SchoolYear::findOrFail((int) $filters['school_year'])->name();
        }

        if (filled($filters['year'] ?? null)) {
            return (string) (int) $filters['year'];
        }

        $years = $services->map(fn (Service $s) => $s->end_date?->format('Y'))->filter()->sort()->values();
        if ($years->isEmpty()) {
            return 'All years';
        }

        return $years->first() === $years->last() ? $years->first() : $years->first().' to '.$years->last();
    }

    /** @param  class-string<Model>  $model */
    private function name(string $model, mixed $id, string $fallback): string
    {
        return filled($id) ? ($model::find((int) $id)?->name ?? $fallback) : $fallback;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function consolidatedSigners(User $user, ?Campus $campus): array
    {
        $signers = [];
        $president = $user->role === Role::President;

        if (! $president) {
            $signers[] = $this->signer('Prepared by', $user, $user->role ?? Role::ExtensionDirector, $user->campus?->name ? $user->campus->name.' Campus' : null);
        }
        // Noted by is the director of the one campus the report covers; several campuses have no single director.
        // The line is left out only when that director is the person who prepared it.
        if ($campus !== null && ! $president) {
            $noted = $this->activeUser(Role::CampusDirector, $campus->id);
            if ($noted === null || $noted->id !== $user->id) {
                $signers[] = $this->signer('Noted by', $noted, Role::CampusDirector, $campus->name.' Campus');
            }
        }
        $signers[] = $president
            ? $this->signer('Approved by', $user, Role::President)
            : $this->signer('Approved by', $this->activeUser(Role::President), Role::President);

        return $signers;
    }

    private function activeUser(Role $role, ?int $campusId = null): ?User
    {
        return User::query()
            ->where('role', $role->value)
            ->where('is_active', true)
            ->when($campusId !== null, fn ($q) => $q->where('campus_id', $campusId))
            ->orderBy('id')
            ->first();
    }

    /**
     * A signature line: the person and their role, or just the role name when nobody holds it.
     *
     * @return array{label: string, name: string, title: ?string}
     */
    private function signer(string $label, ?User $user, Role $role, ?string $campusName = null): array
    {
        if ($user === null) {
            return ['label' => $label, 'name' => $role->label(), 'title' => null];
        }

        $title = ($user->role ?? $role)->label();
        if ($campusName !== null && ($user->role ?? $role) !== Role::President) {
            $title .= ', '.$campusName;
        }

        return ['label' => $label, 'name' => $user->name, 'title' => $title];
    }

    /** @param  array<string, mixed>  $row */
    private function dates(array $row): string
    {
        if ($row['startLabel'] === null && $row['endLabel'] === null) {
            return 'Not stated';
        }

        return ($row['startLabel'] ?? 'Not stated').' to '.($row['endLabel'] ?? 'Not stated');
    }

    private function money(int $cents): string
    {
        return number_format($cents / 100, 2);
    }

    private function plain(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    /** A file name every browser and Windows accepts; it is also the print page's title, which browsers offer as the PDF name. */
    private function fileName(string $name): string
    {
        return trim(preg_replace('/\s+/', ' ', preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|%]/', ' ', $name)));
    }

    /**
     * @param  array<int, array<int, string>>  $meta
     * @param  array<string, mixed>  $totals
     * @param  array<int, array<string, mixed>>  $byCampus
     * @param  array<int, array<string, mixed>>  $byCategory
     * @param  array<int, array<string, mixed>>|null  $byDepartment
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<int, mixed>>
     */
    private function consolidatedCsv(string $scope, array $meta, array $totals, array $byCampus, array $byCategory, ?array $byDepartment, array $rows): array
    {
        $lines = [
            ['Bohol Island State University'], [$scope.' - Extension Services'], ['Consolidated Accomplishment Report'], [],
            ...$meta, [],
            ['Services completed', $totals['services']],
            ['People reached', $totals['reached']],
            ['Barangays served', $totals['barangays']],
            ['Amount spent (PHP)', number_format($totals['spent'], 2, '.', '')],
            [],
        ];
        $summary = function (string $label, array $groups) use (&$lines) {
            $lines[] = [$label, 'Services', 'People reached', 'Amount spent (PHP)'];
            foreach ($groups as $g) {
                $lines[] = [$g['name'], $g['services'], $g['reached'], $this->plain($g['cents'])];
            }
            $lines[] = [];
        };
        if (count($byCampus) > 1) {
            $summary('Campus', $byCampus);
        }
        if ($byDepartment !== null) {
            $summary('Department', $byDepartment);
        }
        $summary('Category', $byCategory);

        $lines[] = ['Code', 'Service', 'Campus', 'Department', 'Category', 'Location', 'Start', 'End', 'People reached', 'Amount spent (PHP)', 'Sectors', 'Partners', 'Outcome'];
        foreach ($rows as $r) {
            $lines[] = [$r['code'], $r['title'], $r['campus'], $r['department'], $r['category'], $r['place'], $r['start'], $r['end'], $r['reached'], $r['cents'] !== null ? $this->plain($r['cents']) : '', $r['sectors'], $r['partners'], $r['narrative']];
        }
        $lines[] = ['Total', '', '', '', '', '', '', '', $totals['reached'], number_format($totals['spent'], 2, '.', ''), '', '', ''];

        return $lines;
    }
}
