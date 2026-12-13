<?php

namespace Database\Factories;

use App\Models\Campus;
use App\Models\Department;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Department>
 */
class DepartmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'campus_id' => Campus::factory(),
            'code' => strtoupper(fake()->unique()->lexify('????')),
            'name' => 'College of '.fake()->words(2, true),
            'is_hidden' => false,
        ];
    }

    public function hidden(): static
    {
        return $this->state(fn () => ['is_hidden' => true]);
    }
}
