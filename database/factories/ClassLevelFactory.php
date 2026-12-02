<?php

namespace Database\Factories;

use App\Models\ClassLevel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClassLevel>
 */
class ClassLevelFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Primary '.fake()->unique()->numberBetween(1, 900),
            'sort_order' => fake()->numberBetween(1, 12),
        ];
    }
}
