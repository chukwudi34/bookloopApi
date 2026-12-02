<?php

namespace Database\Factories;

use App\Models\Listing;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Listing>
 */
class ListingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $price = fake()->numberBetween(1500, 4000) * 100;

        return [
            'seller_id' => User::factory(),
            'title' => fake()->words(3, true),
            'author' => fake()->name(),
            'publisher' => fake()->company(),
            'edition' => 'Revised Edition',
            'isbn' => fake()->numerify('978-978-###-###-#'),
            'city' => fake()->randomElement(['Ijebu Ode', 'Abeokuta', 'Lagos', 'Ibadan']),
            'condition' => fake()->randomElement(['New', 'Like New', 'Good', 'Fair', 'Used']),
            'condition_detail' => 'Good Condition',
            'listing_mode' => 'sale',
            'price_kobo' => $price,
            'original_price_kobo' => (int) round($price * 1.5),
            'description' => fake()->sentence(25),
            'quantity' => 1,
            'status' => 'available',
        ];
    }

    public function sold(): static
    {
        return $this->state(fn (array $attributes) => ['status' => 'sold', 'quantity' => 0]);
    }

    public function exchange(): static
    {
        return $this->state(fn (array $attributes) => ['listing_mode' => 'exchange', 'price_kobo' => 0]);
    }
}
