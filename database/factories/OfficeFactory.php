<?php

namespace Database\Factories;

use App\Models\Office;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Office>
 */
class OfficeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'city' => fake()->city(),
            'phone' => fake()->phoneNumber(),
            'address_line1' => fake()->streetAddress(),
            'address_line2' => fake()->boolean(30) ? 'Suite '.fake()->numberBetween(100, 999) : null,
            'state' => fake()->optional()->randomElement(['CA', 'NY', 'MA', 'NV', 'CT', 'PA', 'TX']),
            'country' => fake()->country(),
            'postal_code' => fake()->postcode(),
            'territory' => fake()->randomElement(['NA', 'EMEA', 'APAC', 'Japan']),
        ];
    }
}
