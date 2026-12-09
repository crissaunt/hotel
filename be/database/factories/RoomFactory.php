<?php

namespace Database\Factories;

use App\Enums\HousekeepingStatus;
use App\Enums\Occupancy;
use App\Models\Room;
use App\Models\RoomType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Room>
 */
class RoomFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => (string) fake()->unique()->numberBetween(100, 999),
            'room_type_id' => RoomType::factory(),
            'floor' => 1,
            'housekeeping_status' => HousekeepingStatus::Clean,
            'housekeeping_occupancy' => Occupancy::Vacant,
            'is_out_of_service' => false,
        ];
    }

    public function dirty(): static
    {
        return $this->state(['housekeeping_status' => HousekeepingStatus::Dirty]);
    }
}
