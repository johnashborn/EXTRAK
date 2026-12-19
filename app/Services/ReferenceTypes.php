<?php

namespace App\Services;

use App\Models\Barangay;
use App\Models\BeneficiarySector;
use App\Models\Campus;
use App\Models\Category;
use App\Models\Department;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The reference lists the President manages, keyed by their URL segment.
 * Campuses can only be renamed; the others can also be added to and hidden.
 */
final class ReferenceTypes
{
    /** type => [model, page title, singular name]. */
    private const TYPES = [
        'campuses' => [Campus::class, 'Campuses', 'campus'],
        'categories' => [Category::class, 'Categories', 'category'],
        'sectors' => [BeneficiarySector::class, 'Beneficiary sectors', 'sector'],
        'barangays' => [Barangay::class, 'Barangays', 'barangay'],
        'departments' => [Department::class, 'Departments', 'department'],
    ];

    /** Types that can be added to and hidden, as a route pattern. */
    public const EDITABLE_PATTERN = 'categories|sectors|barangays|departments';

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::TYPES);
    }

    public static function pattern(): string
    {
        return implode('|', self::all());
    }

    /** @return class-string<Model> */
    public static function model(string $type): string
    {
        return self::TYPES[$type][0];
    }

    public static function title(string $type): string
    {
        return self::TYPES[$type][1];
    }

    public static function singular(string $type): string
    {
        return self::TYPES[$type][2];
    }

    public static function find(string $type, int|string $id): Model
    {
        return self::model($type)::findOrFail($id);
    }

    /**
     * The rows of one list, in display order. Barangays are listed one municipality at a time and
     * departments can be narrowed to one campus; `$parent` is that municipality or campus id.
     *
     * @return Builder<Model>
     */
    public static function query(string $type, ?int $parent = null): Builder
    {
        return match ($type) {
            'campuses' => Campus::query()->orderBy('name'),
            'categories' => Category::query()->orderBy('name'),
            'sectors' => BeneficiarySector::query()->orderBy('position')->orderBy('name'),
            'barangays' => Barangay::query()->where('municipality_id', $parent)->orderBy('name'),
            'departments' => Department::query()->with('campus')
                ->when($parent, fn (Builder $q) => $q->where('campus_id', $parent))
                ->orderBy('campus_id')->orderBy('code'),
        };
    }
}
