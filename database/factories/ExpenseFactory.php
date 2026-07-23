<?php

namespace Database\Factories;

use App\Models\Expense;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Expense>
 */
class ExpenseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'amount' => fake()->randomFloat(2, 5, 300),
            'expense_date' => fake()->dateTimeBetween('-1 month', 'now'),
            'concept' => fake()->words(2, true),
            'created_by' => User::factory(),
        ];
    }
}
