<?php

namespace Database\Factories;

use App\Models\SchoolYear;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SchoolYear>
 */
class SchoolYearFactory extends Factory
{
    public function definition(): array
    {
        return [
            'starts_on' => fake()->unique()->numberBetween(2001, 2099).'-08-11',
        ];
    }
}
