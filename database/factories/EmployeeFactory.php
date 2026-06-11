<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\Office;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'last_name' => fake()->lastName(),
            'first_name' => fake()->firstName(),
            'extension' => 'x'.fake()->numberBetween(100, 9999),
            'email' => fake()->unique()->safeEmail(),
            'office_id' => Office::factory(),
            'reports_to_id' => null,
            'job_title' => fake()->jobTitle(),
        ];
    }
}
