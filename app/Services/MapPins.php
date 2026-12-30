<?php

namespace App\Services;

use App\Enums\ServiceState;
use App\Models\Barangay;
use App\Models\SchoolYear;
use App\Models\Service;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * One pin for every barangay that has a published service, with the services listed under it.
 */
class MapPins
{
    /** The farthest a pin is moved from its town's centre, in degrees (about 0.9 km). */
    private const MAX_OFFSET = 0.008;

    private const MIN_OFFSET = 0.002;

    /** How many services the list under the map shows for one barangay, newest first. */
    public const LISTED = 5;

    /**
     * @param  array<string, mixed>  $filters  campus_id, department_id, category_id, year (the year the service ended), school_year (its id)
     * @return list<array<string, mixed>>
     */
    public function forFilters(array $filters): array
    {
        $services = Service::query()
            ->where('state', ServiceState::Published->value)
            ->when(filled($filters['campus_id'] ?? null), fn (Builder $q) => $q->where('campus_id', (int) $filters['campus_id']))
            ->when(filled($filters['department_id'] ?? null), fn (Builder $q) => $q->where('department_id', (int) $filters['department_id']))
            ->when(filled($filters['category_id'] ?? null), fn (Builder $q) => $q->where('category_id', (int) $filters['category_id']))
            ->when(filled($filters['year'] ?? null), fn (Builder $q) => $q->whereYear('end_date', (int) $filters['year']))
            ->when(filled($filters['school_year'] ?? null), fn (Builder $q) => $q->endedIn(SchoolYear::findOrFail((int) $filters['school_year'])))
            ->whereHas('barangays')
            ->with(['campus', 'department', 'barangays.municipality'])
            ->orderByDesc('end_date')->orderByDesc('id')
            ->get();

        $pins = [];

        foreach ($services as $service) {
            foreach ($service->barangays as $barangay) {
                $pins[$barangay->id] ??= ['barangay' => $barangay, 'services' => []];
                $pins[$barangay->id]['services'][] = $service;
            }
        }

        return collect($pins)
            ->map(fn (array $pin) => $this->pin($pin['barangay'], $pin['services'], $filters))
            ->sortBy([['municipality', 'asc'], ['name', 'asc']])
            ->values()
            ->all();
    }

    /**
     * The same pins grouped by municipality, for the text list under the map.
     * A service held in several barangays of one town is counted once for that town.
     * Each place lists only its newest LISTED services ('listed'); the list links to the rest in the repository.
     * 'search' holds the town's and its barangays' names, lower case, for the list's search box.
     *
     * @param  list<array<string, mixed>>  $pins  the result of forFilters(), already in alphabetical order
     * @return list<array{name: string, service_count: int, search: string, places: list<array<string, mixed>>}>
     */
    public function byMunicipality(array $pins): array
    {
        return collect($pins)
            ->groupBy('municipality')
            ->map(fn (Collection $places, string $name) => [
                'name' => $name,
                'service_count' => $places->pluck('services')->flatten(1)->unique('id')->count(),
                'search' => mb_strtolower($places->pluck('name')->prepend($name)->implode('|')),
                'places' => $places->map(fn (array $place) => $place + [
                    'listed' => array_slice($place['services'], 0, self::LISTED),
                ])->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * 'all_url' opens every one of the pin's services in the repository, with the same filters.
     *
     * @param  list<Service>  $services
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function pin(Barangay $barangay, array $services, array $filters): array
    {
        [$lat, $lng] = $this->position($barangay);
        $campuses = collect($services)->pluck('campus.code')->unique();

        return [
            'barangay_id' => $barangay->id,
            'name' => $barangay->name,
            'municipality' => $barangay->municipality->name,
            'lat' => $lat,
            'lng' => $lng,
            'colour' => $campuses->count() === 1 ? $this->colour($campuses->first()) : config('extrack.campus_colour_neutral'),
            'all_url' => route('services.index', array_filter($filters, fn ($value) => filled($value)) + ['barangay_id' => $barangay->id]),
            'services' => collect($services)->map(fn (Service $service) => [
                'id' => $service->id,
                'code' => $service->code,
                'title' => $service->title,
                'campus' => $service->campus->name,
                'department' => $service->department?->code,
                'colour' => $this->colour($service->campus->code),
                'end_date' => $service->end_date?->toDateString(),
                'url' => route('services.show', $service),
            ])->all(),
        ];
    }

    private function colour(?string $code): string
    {
        return config('extrack.campus_colours')[$code] ?? config('extrack.campus_colour_neutral');
    }

    /**
     * The barangay's own coordinates, or its town's moved a small, fixed amount worked out from the barangay's id
     * (the golden angle spreads neighbours around the centre), so pins in one town do not stack.
     *
     * @return array{float, float}
     */
    private function position(Barangay $barangay): array
    {
        if ($barangay->latitude !== null && $barangay->longitude !== null) {
            return [$barangay->latitude, $barangay->longitude];
        }

        $angle = deg2rad(fmod($barangay->id * 137.50776405, 360));
        $radius = self::MIN_OFFSET + (($barangay->id * 7) % 10) / 9 * (self::MAX_OFFSET - self::MIN_OFFSET);
        $town = $barangay->municipality;

        return [
            round($town->latitude + $radius * sin($angle), 6),
            round($town->longitude + $radius * cos($angle), 6),
        ];
    }
}
