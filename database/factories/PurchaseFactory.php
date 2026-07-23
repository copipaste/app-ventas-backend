<?php

namespace Database\Factories;

use App\Models\Purchase;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Purchase>
 */
class PurchaseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'amount' => fake()->randomFloat(2, 20, 1000),
            'purchase_date' => fake()->dateTimeBetween('-1 month', 'now'),
            'concept' => fake()->words(2, true),
            'responsible_user_id' => User::factory(),
        ];
    }
}
