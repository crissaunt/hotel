<?php

namespace Database\Factories;

use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'registration_number' => fake()->unique()->bothify('REG-#####'),
            'email' => fake()->companyEmail(),
            'billing_address' => fake()->address(),
            'is_active' => true,
        ];
    }
}
