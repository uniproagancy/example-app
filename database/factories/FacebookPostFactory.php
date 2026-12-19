<?php

namespace Database\Factories;

use App\Models\FacebookPost;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FacebookPost>
 */
class FacebookPostFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => fn () => Product::query()->whereDoesntHave('facebookPost')->inRandomOrder()->value('id'),
            'position' => 0,
        ];
    }

    public function posted(?string $at = null): static
    {
        return $this->state(fn () => ['last_posted_at' => $at ?? now()->subDay(), 'posts_count' => 1]);
    }
}
