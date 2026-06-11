<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $buyPrice = fake()->randomFloat(2, 10, 100);

        return [
            'product_name' => fake()->words(3, true),
            'product_line_id' => ProductLine::factory(),
            'product_scale' => fake()->randomElement(['1:10', '1:12', '1:18', '1:24', '1:32', '1:50']),
            'product_vendor' => fake()->company(),
            'product_description' => fake()->paragraph(),
            'quantity_in_stock' => fake()->numberBetween(0, 10000),
            'buy_price' => $buyPrice,
            'msrp' => round($buyPrice * fake()->randomFloat(2, 1.2, 2.5), 2),
        ];
    }
}
