<?php

namespace Database\Factories;

use App\Models\ProductLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductLine>
 */
class ProductLineFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_line' => fake()->unique()->words(2, true),
            'text_description' => fake()->sentence(),
            'html_description' => null,
            'image' => null,
        ];
    }
}
