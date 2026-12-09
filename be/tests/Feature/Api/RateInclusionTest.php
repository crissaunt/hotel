<?php

use App\Enums\StaffRole;
use App\Models\RateInclusion;
use App\Models\RatePlan;
use App\Models\RoomRate;
use App\Models\RoomType;

beforeEach(fn () => property());

test('rate inclusions are assigned to room rates by code', function () {
    actingAsStaff(StaffRole::Admin);
    RoomType::factory()->create(['name' => 'Deluxe King']);
    RatePlan::query()->create(['name' => 'Bed & breakfast', 'code' => 'BB', 'is_active' => true]);
    $this->postJson('/api/admin/catalogs/rateInclusions', ['name' => 'Complimentary breakfast', 'code' => 'cbf'])
        ->assertCreated()->assertJsonPath('data.code', 'CBF');
    $this->postJson('/api/admin/catalogs/rateInclusions', ['name' => 'Free Wi-Fi', 'code' => 'WIFI'])->assertCreated();

    $this->postJson('/api/admin/catalogs/roomRates', ['roomType' => 'Deluxe King', 'rateType' => 'Bed & breakfast', 'amount' => '3500', 'inclusions' => 'CBF, WIFI'])
        ->assertCreated()
        ->assertJsonPath('data.inclusions', 'CBF, WIFI');

    expect(RoomRate::query()->firstOrFail()->inclusions()->count())->toBe(2);
});

test('a room rate cannot name an inclusion that does not exist', function () {
    actingAsStaff(StaffRole::Admin);
    RoomType::factory()->create(['name' => 'Deluxe King']);
    RatePlan::query()->create(['name' => 'Bed & breakfast', 'code' => 'BB', 'is_active' => true]);
    RateInclusion::query()->create(['name' => 'Free Wi-Fi', 'code' => 'WIFI', 'is_active' => true]);

    $this->postJson('/api/admin/catalogs/roomRates', ['roomType' => 'Deluxe King', 'rateType' => 'Bed & breakfast', 'amount' => '3500', 'inclusions' => 'WIFI, NOPE'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('inclusions');
});

test('an inclusion still assigned to a room rate cannot be deleted', function () {
    actingAsStaff(StaffRole::Admin);
    $inclusion = RateInclusion::query()->create(['name' => 'Free Wi-Fi', 'code' => 'WIFI', 'is_active' => true]);
    $rate = RoomRate::query()->create(['room_type_id' => RoomType::factory()->create()->id, 'rate_plan_id' => RatePlan::query()->create(['name' => 'Corporate', 'code' => 'CORP', 'is_active' => true])->id, 'amount' => 3500, 'is_active' => true]);
    $rate->inclusions()->attach($inclusion);

    $this->deleteJson("/api/admin/catalogs/rateInclusions/{$inclusion->id}")->assertUnprocessable();
});
