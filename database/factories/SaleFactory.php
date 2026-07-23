<?php

namespace Database\Factories;

use App\Enums\SaleStatus;
use App\Models\DigitalLink;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sale>
 */
class SaleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'digital_link_id' => DigitalLink::factory()->sold(),
            'seller_id' => User::factory(),
            'price' => fake()->randomFloat(2, 5, 200),
            'sale_date' => now(),
            'status' => SaleStatus::Completed,
        ];
    }
}
