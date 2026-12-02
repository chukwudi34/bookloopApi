<?php

namespace Database\Factories;

use App\Models\ClassLevel;
use App\Models\Subject;
use App\Models\Textbook;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Textbook>
 */
class TextbookFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->words(3, true),
            'author' => fake()->name(),
            'publisher' => fake()->company(),
            'edition' => fake()->randomElement(['1st Edition', '2nd Edition', 'Revised Edition']),
            'isbn' => fake()->unique()->numerify('978-978-###-###-#'),
            'subject_id' => Subject::factory(),
            'class_level_id' => ClassLevel::factory(),
            'new_price_kobo' => fake()->numberBetween(3000, 6000) * 100,
            'description' => fake()->sentence(20),
        ];
    }
}
