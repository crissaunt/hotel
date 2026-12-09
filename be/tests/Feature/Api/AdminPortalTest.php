<?php

use App\Enums\StaffRole;
use App\Models\Guest;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\Role;
use App\Models\RoomType;
use App\Security\Permissions;

beforeEach(fn () => property());

test('only admins can open the admin portal', function () {
    foreach ([StaffRole::FrontOffice, StaffRole::Restaurant, StaffRole::Events, StaffRole::Housekeeping] as $role) {
        actingAsStaff($role);
        $this->getJson('/api/admin/overview')->assertForbidden();
        $this->getJson('/api/admin/catalogs/rooms')->assertForbidden();
    }

    actingAsStaff(StaffRole::Admin);
    $this->getJson('/api/admin/overview')->assertOk();
});

test('an unknown admin list is not found', function () {
    actingAsStaff(StaffRole::Admin);
    $this->getJson('/api/admin/catalogs/spaceships')->assertNotFound();
});

test('the overview counts rooms by their status today', function () {
    actingAsStaff(StaffRole::Admin);
    $type = RoomType::factory()->create();
    cleanRoom('101', $type);
    cleanRoom('102', $type)->update(['housekeeping_status' => 'Dirty']);
    Reservation::factory()->inHouse()->forRoom(cleanRoom('103', $type))->create();

    $this->getJson('/api/admin/overview')
        ->assertOk()
        ->assertJsonPath('data.rooms.total', 3)
        ->assertJsonPath('data.rooms.ready', 1)
        ->assertJsonPath('data.rooms.needs_cleaning', 1)
        ->assertJsonPath('data.rooms.occupied', 1)
        ->assertJsonPath('data.reservations.in_house', 1);
});

test('rooms are added, edited and listed with their live status code', function () {
    actingAsStaff(StaffRole::Admin);
    RoomType::factory()->create(['name' => 'Deluxe']);

    $id = $this->postJson('/api/admin/catalogs/rooms', ['number' => '401', 'type' => 'Deluxe', 'floor' => '4', 'view' => 'Sea'])
        ->assertCreated()
        ->assertJsonPath('data.code', 'VC')
        ->json('data.id');

    $this->patchJson("/api/admin/catalogs/rooms/{$id}", ['number' => '401', 'type' => 'Deluxe', 'floor' => '4', 'service' => 'Out of service'])
        ->assertOk()
        ->assertJsonPath('data.code', 'OOO');

    $this->postJson('/api/admin/catalogs/rooms', ['number' => '401', 'type' => 'Deluxe', 'floor' => '4'])
        ->assertUnprocessable()->assertJsonValidationErrors('number');
    $this->postJson('/api/admin/catalogs/rooms', ['number' => '402', 'type' => 'Penthouse', 'floor' => '4'])
        ->assertUnprocessable()->assertJsonValidationErrors('type');
});

test('a room with bookings on record cannot be deleted', function () {
    actingAsStaff(StaffRole::Admin);
    $room = cleanRoom();
    Reservation::factory()->forRoom($room)->create();

    $this->deleteJson("/api/admin/catalogs/rooms/{$room->id}")
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Room 101 has bookings on record. Take it out of service instead of deleting it.');
});

test('room rates are priced per room type and rate type', function () {
    actingAsStaff(StaffRole::Admin);
    RoomType::factory()->create(['name' => 'Standard']);
    RatePlan::query()->create(['name' => 'Corporate', 'code' => 'CORP', 'is_active' => true]);

    $this->postJson('/api/admin/catalogs/roomRates', ['roomType' => 'Standard', 'rateType' => 'Corporate', 'amount' => '199', 'from' => '2026-12-01', 'to' => '2026-11-01'])
        ->assertUnprocessable()->assertJsonValidationErrors('to');

    $this->postJson('/api/admin/catalogs/roomRates', ['roomType' => 'Standard', 'rateType' => 'Corporate', 'amount' => '199', 'from' => '2026-12-01', 'to' => '2026-12-31'])
        ->assertCreated()
        ->assertJsonPath('data.amount', '199.00')
        ->assertJsonPath('data.rateType', 'Corporate');

    $this->getJson('/api/admin/catalogs/rateTypes')->assertJsonPath('data.0.rates', '1');
});

test('the best available rate cannot be deleted or switched off', function () {
    actingAsStaff(StaffRole::Admin);
    $bar = RatePlan::query()->create(['name' => 'Best available', 'code' => RatePlan::BEST_AVAILABLE, 'is_active' => true]);

    $this->deleteJson("/api/admin/catalogs/rateTypes/{$bar->id}")->assertUnprocessable();
    $this->patchJson("/api/admin/catalogs/rateTypes/{$bar->id}", ['name' => 'Best available', 'code' => 'BAR', 'status' => 'Inactive'])
        ->assertUnprocessable()->assertJsonValidationErrors('status');
});

test('a guest preference must belong to a guest in the directory', function () {
    actingAsStaff(StaffRole::Admin);
    Guest::factory()->create(['first_name' => 'Ana Marie', 'last_name' => 'Reyes']);

    $this->postJson('/api/admin/catalogs/preferences', ['guest' => 'Nobody Here', 'category' => 'Dietary', 'preference' => 'Vegetarian'])
        ->assertUnprocessable()->assertJsonValidationErrors('guest');

    $this->postJson('/api/admin/catalogs/preferences', ['guest' => 'ana marie  REYES', 'category' => 'Dietary', 'preference' => 'Vegetarian'])
        ->assertCreated()
        ->assertJsonPath('data.guest', 'Ana Marie Reyes');
});

test('staff roles are built in: they can be renamed or switched off but not added or deleted', function () {
    actingAsStaff(StaffRole::Admin);
    $cashier = Role::query()->where('code', StaffRole::FrontOffice->value)->firstOrFail();

    $this->getJson('/api/admin/catalogs/userRoles')->assertOk()
        ->assertJsonFragment(['code' => 'front_office', 'access' => Permissions::describe(StaffRole::FrontOffice)]);

    $this->patchJson("/api/admin/catalogs/userRoles/{$cashier->id}", ['name' => 'Cashier & billing', 'level' => 'Staff', 'scope' => 'Payments', 'status' => 'Inactive'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Cashier & billing')
        ->assertJsonPath('data.code', 'front_office')
        ->assertJsonPath('data.status', 'Inactive');
    $this->deleteJson("/api/admin/catalogs/userRoles/{$cashier->id}")->assertUnprocessable();

    $this->postJson('/api/admin/catalogs/userRoles', ['name' => 'Concierge', 'level' => 'Staff', 'scope' => 'Read-only front office'])->assertUnprocessable();
    expect(Role::query()->where('name', 'Concierge')->exists())->toBeFalse();
});

test('the admin role cannot be switched off', function () {
    actingAsStaff(StaffRole::Admin);
    $admin = Role::query()->where('code', StaffRole::Admin->value)->firstOrFail();

    $this->patchJson("/api/admin/catalogs/userRoles/{$admin->id}", ['name' => 'Administrator', 'level' => 'Full access', 'scope' => 'Admin portal only', 'status' => 'Inactive'])
        ->assertJsonValidationErrors('status');
});

test('every permission has a plain-language name for the User roles page', function () {
    expect(array_keys(Permissions::LABELS))->toEqual(array_keys(Permissions::map()));
});

test('service charges, policies and amenities are stored', function () {
    actingAsStaff(StaffRole::Admin);

    $this->postJson('/api/admin/catalogs/serviceCharges', ['name' => 'Late checkout', 'code' => 'lco', 'department' => 'Front office', 'amount' => '500'])
        ->assertCreated()->assertJsonPath('data.code', 'LCO');
    $this->postJson('/api/admin/catalogs/policies', ['name' => 'Quiet hours', 'category' => 'Guest conduct', 'summary' => '22:00 to 07:00', 'status' => 'Published'])
        ->assertCreated();
    $this->postJson('/api/admin/catalogs/amenities', ['name' => 'Wi-Fi', 'category' => 'Technology', 'location' => 'All rooms'])
        ->assertCreated()->assertJsonPath('data.location', 'All rooms');

    $this->getJson('/api/admin/overview')
        ->assertJsonPath('data.service_charges', 1)
        ->assertJsonPath('data.policies', 1)
        ->assertJsonPath('data.amenities', 1);
});
