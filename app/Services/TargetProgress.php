<?php

namespace App\Services;

use App\Enums\ServiceState;
use App\Models\Campus;
use App\Models\Department;
use App\Models\SchoolYear;
use App\Models\Service;
use App\Models\Target;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Progress against the targets of a school year: published records whose end date falls inside it. Nothing is stored.
 * An instance reads each school year's records and targets once and keeps them, so make a new one after a write.
 */
class TargetProgress
{
    /** @var array<int, array{start:string, end:string, records:Collection, targets:Collection}> keyed by school year id */
    private array $years = [];

    /** The first day a completed service still counts as recent, worked out once. */
    private ?string $quietSince = null;

    public function university(SchoolYear $year): Progress
    {
        $data = $this->load($year);
        $target = $data['targets']->first(fn (Target $t) => $t->campus_id === null && $t->department_id === null);

        return $this->measure($data, $data['records'], $target?->services_target);
    }

    /**
     * @return array<int, Progress> every campus, keyed by id, in name order
     */
    public function campuses(SchoolYear $year): array
    {
        $data = $this->load($year);
        $records = $data['records']->groupBy('campus_id');
        $targets = $data['targets']->whereNull('department_id')->whereNotNull('campus_id')->keyBy('campus_id');

        return Campus::orderBy('name')->get(['id'])
            ->mapWithKeys(fn (Campus $c) => [
                $c->id => $this->measure($data, $records->get($c->id, collect()), $targets->get($c->id)?->services_target),
            ])->all();
    }

    public function campus(SchoolYear $year, Campus $campus): Progress
    {
        $data = $this->load($year);
        $target = $data['targets']->first(fn (Target $t) => $t->campus_id === $campus->id && $t->department_id === null);

        return $this->measure($data, $data['records']->where('campus_id', $campus->id), $target?->services_target);
    }

    /**
     * The campus's visible departments, plus hidden ones that have a target or records in the school year, by code.
     * Records with no department come last under '', which never has a target and is never flagged.
     *
     * @return array<int|string, Progress> keyed by department id
     */
    public function departments(SchoolYear $year, Campus $campus): array
    {
        $data = $this->load($year);
        $records = $data['records']->where('campus_id', $campus->id)->groupBy('department_id');
        $targets = $data['targets']->where('campus_id', $campus->id)->whereNotNull('department_id')->keyBy('department_id');
        $inYear = $this->inYear($data, $data['records']->where('campus_id', $campus->id))->groupBy('department_id');

        $listed = $inYear->keys()->merge($targets->keys())->filter()->all();

        $rows = Department::where('campus_id', $campus->id)
            ->where(fn (Builder $q) => $q->where('is_hidden', false)->orWhereIn('id', $listed))
            ->orderBy('code')->get(['id'])
            ->mapWithKeys(fn (Department $d) => [
                $d->id => $this->measure($data, $records->get($d->id, collect()), $targets->get($d->id)?->services_target),
            ])->all();

        if ($inYear->has('')) {
            $rows[''] = new Progress($inYear->get('')->count(), null, behind: false, quiet: false);
        }

        return $rows;
    }

    public function department(SchoolYear $year, Department $department): Progress
    {
        $data = $this->load($year);
        $records = $data['records']->where('campus_id', $department->campus_id)->where('department_id', $department->id);
        $target = $data['targets']->first(fn (Target $t) => $t->department_id === $department->id);

        return $this->measure($data, $records, $target?->services_target);
    }

    /** The newest end date inside the school year, for a campus or one of its departments. */
    public function latestEnd(SchoolYear $year, Campus $campus, ?Department $department = null): ?CarbonImmutable
    {
        $data = $this->load($year);
        $records = $data['records']->where('campus_id', $campus->id)
            ->when($department, fn (Collection $r) => $r->where('department_id', $department->id));

        $latest = $this->inYear($data, $records)->max('end');

        return $latest === null ? null : CarbonImmutable::parse($latest);
    }

    /**
     * One query for the records and one for the targets. The records reach back past the school year's start when the
     * "quiet" window does.
     *
     * @return array{start:string, end:string, records:Collection, targets:Collection}
     */
    private function load(SchoolYear $year): array
    {
        return $this->years[$year->getKey()] ??= (function () use ($year) {
            $start = $year->starts_on->toDateString();
            $end = $year->endsOn()->toDateString();

            $records = Service::query()
                ->where('state', ServiceState::Published->value)
                ->whereDate('end_date', '>=', min($start, $this->quietSince()))
                ->whereDate('end_date', '<=', $end)
                ->get(['campus_id', 'department_id', 'end_date'])
                ->toBase()
                ->map(fn (Service $s) => [
                    'campus_id' => $s->campus_id,
                    'department_id' => $s->department_id,
                    'end' => $s->end_date->toDateString(),
                ]);

            return ['start' => $start, 'end' => $end, 'records' => $records, 'targets' => $year->targets()->get()->toBase()];
        })();
    }

    /** The records of one scope that ended inside the school year. */
    private function inYear(array $data, Collection $records): Collection
    {
        return $records->where('end', '>=', $data['start'])->where('end', '<=', $data['end']);
    }

    /**
     * @param  Collection  $records  every loaded record of the scope, in the school year or not
     */
    private function measure(array $data, Collection $records, ?int $target): Progress
    {
        $done = $this->inYear($data, $records)->count();
        $today = CarbonImmutable::today()->toDateString();
        $current = $today >= $data['start'] && $today <= $data['end'];

        $since = $this->quietSince();
        $quiet = $current && ! $records->contains(fn (array $r) => $r['end'] >= $since && $r['end'] <= $today);

        return new Progress($done, $target, $this->isBehind($data, $done, $target), $quiet);
    }

    /**
     * In the current school year, behind the share of the target that matches the share of the year gone by; once the
     * year is over, behind means the target was not met.
     */
    private function isBehind(array $data, int $done, ?int $target): bool
    {
        $today = CarbonImmutable::today();
        $start = CarbonImmutable::parse($data['start']);
        $end = CarbonImmutable::parse($data['end']);

        if ($target === null || $today < $start) {
            return false;
        }

        if ($today > $end) {
            return $done < $target;
        }

        $elapsed = (int) $start->diffInDays($today);
        $total = (int) $start->diffInDays($end) + 1;

        return $done < intdiv($target * $elapsed, $total);
    }

    private function quietSince(): string
    {
        return $this->quietSince ??= CarbonImmutable::today()->subDays((int) config('extrack.tracking.quiet_days'))->toDateString();
    }
}
