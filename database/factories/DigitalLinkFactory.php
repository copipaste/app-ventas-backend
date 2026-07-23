<?php

namespace Database\Factories;

use App\Enums\LinkState;
use App\Models\DigitalLink;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DigitalLink>
 */
class DigitalLinkFactory extends Factory
{
    public function definition(): array
    {
        return [
            'url' => fake()->unique()->url(),
            'title' => fake()->words(3, true),
            'state' => LinkState::Available,
            'created_by' => User::factory(),
        ];
    }

    public function sold(): static
    {
        return $this->state(fn (array $attributes) => [
            'state' => LinkState::Sold,
            'sold_by' => User::factory(),
            'sold_at' => now(),
        ]);
    }

    public function reserved(): static
    {
        return $this->state(fn (array $attributes) => [
            'state' => LinkState::Reserved,
            'reserved_by' => User::factory(),
            'reserved_at' => now(),
        ]);
    }
}
