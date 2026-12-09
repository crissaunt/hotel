<?php

namespace Database\Seeders;

use App\Enums\HousekeepingStatus;
use App\Enums\MealPlan;
use App\Enums\Occupancy;
use App\Models\Amenity;
use App\Models\RateInclusion;
use App\Models\RatePlan;
use App\Models\Room;
use App\Models\RoomRate;
use App\Models\RoomType;
use Illuminate\Database\Seeder;

/**
 * Five sample records for each Front Office Setup list in the admin portal:
 * rooms, room types, amenities, rate types, room rates and rate inclusions.
 *
 * Safe to run on a database that already has data: records are matched by their code, name or number,
 * and an existing record is never changed. Run it with: php artisan db:seed --class=AdminSetupDemoSeeder
 */
class AdminSetupDemoSeeder extends Seeder
{
    public function run(): void
    {
        $types = [];
        foreach ([
            ['STD', 'Standard', 2, 'Queen', 'Cosy room with a queen bed, work desk and city view.'],
            ['TWN', 'Twin', 2, 'Two singles', 'Two single beds, ideal for friends or colleagues sharing.'],
            ['DLX', 'Deluxe', 2, 'King', 'Larger room with a king bed, seating area and bathtub.'],
            ['FAM', 'Family', 4, 'Two queens', 'Two queen beds with space for a family of four.'],
            ['SUI', 'Suite', 3, 'King and sofa bed', 'Separate living room, king bed and a sofa bed.'],
        ] as [$code, $name, $guests, $beds, $description]) {
            $types[$code] = RoomType::query()->firstOrCreate(['code' => $code], [
                'name' => $name, 'max_occupancy' => $guests, 'bed_setup' => $beds, 'description' => $description, 'is_active' => true,
            ]);
        }

        // One room of each type, so every room type can be booked.
        foreach ([
            ['101', 'STD', 1, 'Main Wing'],
            ['105', 'TWN', 1, 'Main Wing'],
            ['201', 'DLX', 2, 'Main Wing'],
            ['401', 'FAM', 4, 'Garden Wing'],
            ['301', 'SUI', 3, 'Main Wing'],
        ] as [$number, $code, $floor, $building]) {
            Room::query()->firstOrCreate(['number' => $number], [
                'room_type_id' => $types[$code]->id,
                'floor' => $floor,
                'building' => $building,
                'operational_status' => 'Ready',
                'housekeeping_status' => HousekeepingStatus::Clean,
                'housekeeping_occupancy' => Occupancy::Vacant,
                'is_out_of_service' => false,
            ]);
        }

        $amenities = [];
        foreach ([
            ['Air conditioning', 'In-room', 'Individually controlled split-type air conditioning.'],
            ['Free Wi-Fi', 'Technology', 'High-speed wireless internet in rooms and public areas.'],
            ['Smart TV', 'Technology', '43-inch smart TV with cable and streaming apps.'],
            ['Hot and cold shower', 'Bathroom', 'Rain shower with hot water and toiletries.'],
            ['Swimming pool', 'Property', 'Outdoor pool open 6:00 to 21:00.'],
        ] as [$name, $category, $description]) {
            $amenities[$name] = Amenity::query()->firstOrCreate(['name' => $name], [
                'category' => $category, 'availability_status' => 'Available', 'description' => $description,
            ]);
        }
        // Every room type has the in-room amenities; the pool is a property amenity, not linked to a room type.
        foreach (['Air conditioning' => 'Room', 'Free Wi-Fi' => 'Room', 'Smart TV' => 'Room', 'Hot and cold shower' => 'Bathroom'] as $name => $location) {
            $amenities[$name]->roomTypes()->syncWithoutDetaching(
                collect($types)->mapWithKeys(fn (RoomType $type) => [$type->id => ['location' => $location]])->all(),
            );
        }

        $plans = [];
        foreach ([
            // BAR (best available rate) must exist: bookings without a chosen rate use it.
            [RatePlan::BEST_AVAILABLE, 'Best available rate', MealPlan::RoomOnly, 'Pay at Hotel', 'Free cancellation until 18:00 on the day before arrival', 1],
            ['BB', 'Bed and breakfast', MealPlan::BedAndBreakfast, 'Pay at Hotel', 'Free cancellation until 18:00 on the day before arrival', 2],
            ['HB', 'Half board', MealPlan::HalfBoard, '50% Deposit', 'Deposit refunded if cancelled 3 days before arrival', 3],
            ['FB', 'Full board', MealPlan::FullBoard, 'First Night Deposit', 'First night charged if cancelled within 48 hours', 4],
            ['ADV', 'Advance purchase', MealPlan::RoomOnly, 'Full Prepayment', 'Non-refundable', 5],
        ] as [$code, $name, $mealPlan, $payment, $cancellation, $order]) {
            $plans[$code] = RatePlan::query()->firstOrCreate(['code' => $code], [
                'name' => $name, 'meal_plan' => $mealPlan, 'payment_terms' => $payment, 'cancellation_terms' => $cancellation,
                'sort_order' => $order, 'is_active' => true,
            ]);
        }

        $inclusions = [];
        foreach ([
            ['WIFI', 'Free Wi-Fi', 1],
            ['WATER', 'Two bottles of water daily', 2],
            ['PARK', 'Free parking', 3],
            ['POOL', 'Pool and gym access', 4],
            ['LATE', 'Late check-out until 14:00', 5],
        ] as [$code, $name, $order]) {
            $inclusions[$code] = RateInclusion::query()->firstOrCreate(['code' => $code], ['name' => $name, 'sort_order' => $order, 'is_active' => true]);
        }

        // Best available rate for each room type, nightly, in pesos and valid on every date.
        foreach (['STD' => '2500.00', 'TWN' => '2800.00', 'DLX' => '3500.00', 'FAM' => '4800.00', 'SUI' => '6500.00'] as $code => $amount) {
            $rate = RoomRate::query()->firstOrCreate(
                ['room_type_id' => $types[$code]->id, 'rate_plan_id' => $plans[RatePlan::BEST_AVAILABLE]->id],
                ['amount' => $amount, 'currency' => 'PHP', 'valid_from' => null, 'valid_to' => null, 'is_active' => true],
            );
            $included = ['WIFI', 'WATER', 'PARK', 'POOL', ...($code === 'SUI' ? ['LATE'] : [])];
            $rate->inclusions()->syncWithoutDetaching(array_map(fn (string $key) => $inclusions[$key]->id, $included));
        }
    }
}
