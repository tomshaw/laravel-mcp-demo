<?php

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $orderDate = fake()->dateTimeBetween('-1 year', 'now');
        $requiredDate = (clone $orderDate)->modify('+'.fake()->numberBetween(3, 14).' days');

        return [
            'order_date' => $orderDate,
            'required_date' => $requiredDate,
            'shipped_date' => fake()->optional()->dateTimeBetween($orderDate, $requiredDate),
            'status' => fake()->randomElement(OrderStatus::cases()),
            'comments' => fake()->optional()->sentence(),
            'customer_id' => Customer::factory(),
        ];
    }
}
