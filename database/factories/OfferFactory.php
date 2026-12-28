<?php

namespace Database\Factories;

use App\Models\Offer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Offer>
 */
class OfferFactory extends Factory
{
    public function definition(): array
    {
        return [
            'slug' => fake()->unique()->slug(3),
            'title' => ['ka' => fake()->sentence(4)],
            'text' => ['ka' => fake()->sentence(10)],
            'body' => ['ka' => '<p>'.fake()->paragraph().'</p>'],
            'position' => 0,
            'is_active' => true,
            'starts_at' => now()->subDays(3),
            'ends_at' => now()->addDays(7),
        ];
    }

    public function ended(): static
    {
        return $this->state(fn () => ['starts_at' => now()->subDays(20), 'ends_at' => now()->subDay()]);
    }

    public function scheduled(): static
    {
        return $this->state(fn () => ['starts_at' => now()->addDay(), 'ends_at' => now()->addDays(9)]);
    }
}
