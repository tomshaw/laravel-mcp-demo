<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Classic Models sample data, seeded in foreign-key dependency order.
        $this->call([
            ProductLineSeeder::class,
            ProductSeeder::class,
            OfficeSeeder::class,
            EmployeeSeeder::class,
            CustomerSeeder::class,
            OrderSeeder::class,
            PaymentSeeder::class,
            OrderDetailSeeder::class,
        ]);
    }
}
