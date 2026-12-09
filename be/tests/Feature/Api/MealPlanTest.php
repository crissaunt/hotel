<?php

use App\Enums\StaffRole;
use App\Models\RatePlan;
use App\Models\RoomRate;
use App\Models\RoomType;

beforeEach(fn () => property());

/** A room type sold room only (BAR) and bed & breakfast. */
function roomTypeWithMealPlans(): RoomType
{
    $type = RoomType::factory()->create(['name' => 'Deluxe']);
    $roomOnly = RatePlan::query()->create(['name' => 'Best available rate', 'code' => RatePlan::BEST_AVAILABLE, 'meal_plan' => 'RO', 'included_meals' => [], 'sort_order' => 0]);
    $breakfast = RatePlan::query()->create(['name' => 'Bed & breakfast', 'code' => 'BB', 'meal_plan' => 'BB', 'included_meals' => ['Breakfast'], 'sort_order' => 1]);
    RoomRate::query()->create(['room_type_id' => $type->id, 'rate_plan_id' => $roomOnly->id, 'amount' => '2500.00', 'currency' => 'PHP', 'is_active' => true]);
    RoomRate::query()->create(['room_type_id' => $type->id, 'rate_plan_id' => $breakfast->id, 'amount' => '2900.00', 'currency' => 'PHP', 'is_active' => true]);
    cleanRoom('201', $type);

    return $type;
}

test('room types list every meal plan with its price', function () {
    actingAsStaff(StaffRole::FrontOffice);
    roomTypeWithMealPlans();

    $this->getJson('/api/room-types')
        ->assertOk()
        ->assertJsonPath('data.0.rate', '2500.00')
        ->assertJsonPath('data.0.rate_plans.1.meal_plan', 'BB')
        ->assertJsonPath('data.0.rate_plans.1.included_meals', ['Breakfast'])
        ->assertJsonPath('data.0.rate_plans.1.rate', '2900.00');
});

test('a bed and breakfast booking is priced on the BB rate and keeps its meals', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = roomTypeWithMealPlans();

    $this->postJson('/api/reservations', [
        'guest' => ['first_name' => 'Ana', 'last_name' => 'Cruz', 'phone' => '0917 000 0000', 'nationality' => 'Filipino'],
        'room_type_id' => $type->id,
        'check_in' => '2026-11-24',
        'check_out' => '2026-11-26',
        'rate_plan_code' => 'BB',
    ])
        ->assertCreated()
        ->assertJsonPath('data.nightly_rate', '2900.00')
        ->assertJsonPath('data.meal_plan', 'BB')
        ->assertJsonPath('data.included_meals', ['Breakfast'])
        ->assertJsonPath('data.rate_plan_name', 'Bed & breakfast');
});

test('a booking without a rate plan is room only', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = roomTypeWithMealPlans();

    $this->postJson('/api/reservations', [
        'guest' => ['first_name' => 'Ben', 'last_name' => 'Reyes', 'phone' => '0917 000 0000', 'nationality' => 'Filipino'],
        'room_type_id' => $type->id,
        'check_in' => '2026-11-24',
        'check_out' => '2026-11-25',
    ])
        ->assertCreated()
        ->assertJsonPath('data.nightly_rate', '2500.00')
        ->assertJsonPath('data.meal_plan', 'RO')
        ->assertJsonPath('data.included_meals', []);
});
