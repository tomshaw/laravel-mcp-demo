<?php

namespace Database\Factories;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_name' => fake()->company(),
            'contact_last_name' => fake()->lastName(),
            'contact_first_name' => fake()->firstName(),
            'phone' => fake()->phoneNumber(),
            'address_line1' => fake()->streetAddress(),
            'address_line2' => fake()->boolean(30) ? 'Suite '.fake()->numberBetween(100, 999) : null,
            'city' => fake()->city(),
            'state' => fake()->optional()->randomElement(['CA', 'NY', 'MA', 'NV', 'CT', 'PA', 'TX']),
            'postal_code' => fake()->optional()->postcode(),
            'country' => fake()->country(),
            'sales_rep_employee_id' => null,
            'credit_limit' => fake()->optional()->randomFloat(2, 1000, 250000),
        ];
    }
}
