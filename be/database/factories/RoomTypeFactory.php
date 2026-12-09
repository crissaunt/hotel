<?php

namespace Database\Factories;

use App\Models\RoomType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoomType>
 */
class RoomTypeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->randomElement(['Standard', 'Deluxe', 'Executive', 'Suite', 'Family']);

        return [
            'name' => $name,
            'code' => strtoupper(substr($name, 0, 3)),
            'max_occupancy' => 2,
            'bed_setup' => 'Queen',
            'is_active' => true,
        ];
    }
}
