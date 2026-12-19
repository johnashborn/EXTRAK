<?php

namespace App\Services;

use App\Enums\ServiceState;
use App\Models\Campus;
use App\Models\Department;
use App\Models\Service;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The figures behind the dashboards: published records whose end date falls in one year,
 * for every campus or for a single one.
 */
class DashboardStats
{
    private const MIN_YEAR = 2000;

    private const MAX_YEAR = 2100;

    private const RECENT = 5;

    /** The requested year, or the current year when it is missing, repeated or not a sensible number. */
    public function resolveYear(mixed $requested): int
    {
        if (is_string($requested) && ctype_digit($requested)) {
            $year = (int) $requested;

            if ($year >= self::MIN_YEAR && $year <= self::MAX_YEAR) {
                return $year;
            }
        }

        return (int) now()->year;
    }

    /**
     * The years with published records, plus the current year, newest first.
     *
     * @return list<int>
     */
    public function years(?Campus $campus = null): array
    {
        $years = $this->published($campus)->whereNotNull('end_date')->pluck('end_date')
            ->map(fn ($date) => (int) $date->format('Y'))
            ->push((int) now()->year)
            ->unique()->sortDesc()->values();

        return $years->all();
    }

    /**
     * @return array{services:int, reached:int, barangays:int, spent:float,
     *     by_campus:list<array{id:int, campus:string, services:int, reached:int, barangays:int, spent:float}>,
     *     by_category:list<array{id:?int, category:string, services:int}>, recent:Collection<int, Service>}
     */
    public function forYear(int $year, ?Campus $campus = null): array
    {
        $inYear = fn (): Builder => $this->published($campus)->whereYear('end_date', $year);

        $ids = $inYear()->pluck('id');
        $services = $inYear()->with('category:id,name')->get(['id', 'campus_id', 'category_id', 'beneficiaries', 'amount_spent']);
        $places = DB::table('service_barangay')->whereIn('service_id', $ids)->get(['service_id', 'barangay_id']);

        $campuses = Campus::orderBy('name')->when($campus, fn ($q) => $q->whereKey($campus->id))->get();

        return [
            'services' => $ids->count(),
            'reached' => (int) $services->sum('beneficiaries'),
            'barangays' => $places->unique('barangay_id')->count(),
            'spent' => (float) $inYear()->sum('amount_spent'),
            'by_campus' => $campuses->map(function (Campus $c) use ($services, $places) {
                $own = $services->where('campus_id', $c->id);

                return [
                    'id' => $c->id,
                    'campus' => $c->name,
                    'services' => $own->count(),
                    'reached' => (int) $own->sum('beneficiaries'),
                    'barangays' => $places->whereIn('service_id', $own->pluck('id'))->unique('barangay_id')->count(),
                    'spent' => round((float) $own->sum('amount_spent'), 2),
                ];
            })->values()->all(),
            'by_category' => $services->groupBy(fn (Service $s) => $s->category?->name ?? 'No category')
                ->map(fn (Collection $group, string $name) => ['id' => $group->first()->category_id, 'category' => $name, 'services' => $group->count()])
                ->sortByDesc('services')->values()->all(),
            'recent' => $inYear()->with(['campus:id,name', 'category:id,name'])
                ->orderByDesc('published_at')->orderByDesc('id')->limit(self::RECENT)->get(),
        ];
    }

    /**
     * Published records of the year for each department of one campus: every visible department (even with none),
     * any hidden department that has records that year, and "Unassigned" (id null) when a record has no department.
     * Most services first, then by code, with "Unassigned" last.
     *
     * @return list<array{id:?int, code:string, name:string, services:int, reached:int}>
     */
    public function byDepartment(int $year, Campus $campus): array
    {
        $records = $this->published($campus)->whereYear('end_date', $year)->get(['id', 'department_id', 'beneficiaries'])->groupBy('department_id');

        $rows = Department::where('campus_id', $campus->id)
            ->where(fn (Builder $q) => $q->where('is_hidden', false)->orWhereIn('id', $records->keys()->filter()->all()))
            ->get()
            ->map(fn (Department $d) => [
                'id' => $d->id,
                'code' => $d->code,
                'name' => $d->name,
                'services' => $records->get($d->id, collect())->count(),
                'reached' => (int) $records->get($d->id, collect())->sum('beneficiaries'),
            ]);

        if ($records->has('')) {
            $rows->push([
                'id' => null,
                'code' => 'Unassigned',
                'name' => 'Unassigned',
                'services' => $records->get('')->count(),
                'reached' => (int) $records->get('')->sum('beneficiaries'),
            ]);
        }

        // Busiest first; "Unassigned" always last so it never reads like a department.
        return $rows->sortBy([
            fn (array $a, array $b) => ($a['id'] === null) <=> ($b['id'] === null),
            ['services', 'desc'],
            ['code', 'asc'],
        ])->values()->all();
    }

    /**
     * The campus's drafts, newest edit first; only one department's when `$departmentId` is given.
     *
     * @return Collection<int, Service>
     */
    public function drafts(Campus $campus, int $limit = 8, ?int $departmentId = null): Collection
    {
        return Service::where('campus_id', $campus->id)
            ->when($departmentId, fn (Builder $q) => $q->where('department_id', $departmentId))
            ->where('state', ServiceState::Draft->value)
            ->with('encoder:id,name')
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->limit($limit)->get();
    }

    /** @return Builder<Service> */
    private function published(?Campus $campus): Builder
    {
        return Service::query()
            ->where('state', ServiceState::Published->value)
            ->when($campus, fn (Builder $q) => $q->where('campus_id', $campus->id));
    }
}
