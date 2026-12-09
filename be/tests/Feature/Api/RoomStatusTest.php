<?php

use App\Enums\StaffRole;
use App\Models\Reservation;
use App\Models\Room;

beforeEach(fn () => property());

test('a room that passes inspection shows as vacant inspected and can be sold', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $room = Room::factory()->create(['number' => '105', 'housekeeping_status' => 'Inspection']);

    $this->patchJson("/api/rooms/{$room->id}", ['housekeeping_status' => 'Clean'])
        ->assertOk()
        ->assertJsonPath('data.status_code.code', 'VI');

    $reservation = Reservation::factory()->forRoom($room)->create();
    $this->postJson("/api/reservations/{$reservation->id}/check-in", [
        'identity_type' => 'Passport', 'identity_verified' => true, 'key_issued' => true,
        'payment_guarantee' => 'Card pre-authorized', 'guarantee_reference' => 'AUTH-1',
    ])->assertOk();
});

test('a room cleaned without inspection stays vacant clean', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $room = Room::factory()->dirty()->create(['number' => '106']);

    $this->patchJson("/api/rooms/{$room->id}", ['housekeeping_status' => 'Clean'])
        ->assertOk()
        ->assertJsonPath('data.status_code.code', 'VC');
});

test('a room needing a touch-up is pick up and cannot be given to a guest', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $room = Room::factory()->create(['number' => '107']);

    $this->patchJson("/api/rooms/{$room->id}", ['housekeeping_status' => 'Pick up'])
        ->assertOk()
        ->assertJsonPath('data.status_code.code', 'PU');

    $reservation = Reservation::factory()->forRoom($room)->create();
    $this->postJson("/api/reservations/{$reservation->id}/check-in", [
        'identity_type' => 'Passport', 'identity_verified' => true, 'key_issued' => true,
        'payment_guarantee' => 'Card pre-authorized', 'guarantee_reference' => 'AUTH-1',
    ])->assertUnprocessable();
});

test('do not disturb is kept on an occupied room and cleared when it is vacated', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $room = Room::factory()->create(['number' => '108', 'housekeeping_occupancy' => 'Occupied']);

    $this->patchJson("/api/rooms/{$room->id}", ['service_request' => 'DND'])
        ->assertOk()
        ->assertJsonPath('data.service_request.code', 'DND');

    $room->update(['housekeeping_occupancy' => 'Vacant']);

    expect($room->fresh()->service_request)->toBeNull();
});

test('a make up room request is cleared once housekeeping has serviced the room', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $room = Room::factory()->create(['number' => '109', 'housekeeping_occupancy' => 'Occupied', 'housekeeping_status' => 'Dirty']);

    $this->patchJson("/api/rooms/{$room->id}", ['service_request' => 'MUR'])->assertOk();
    $this->patchJson("/api/rooms/{$room->id}", ['housekeeping_status' => 'Cleaning'])
        ->assertJsonPath('data.service_request.code', 'MUR');
    $this->patchJson("/api/rooms/{$room->id}", ['housekeeping_status' => 'Inspection'])
        ->assertOk()
        ->assertJsonPath('data.service_request', null);
});

test('a room with a guest checked in cannot be taken out of order', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $room = Room::factory()->create(['number' => '102']);
    Reservation::factory()->forRoom($room)->inHouse()->create();

    $this->patchJson("/api/rooms/{$room->id}", ['is_out_of_service' => true])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Room 102 has a guest checked in. Move the guest to another room before taking it out of order.');

    expect($room->fresh()->is_out_of_service)->toBeFalse();
});

test('an empty room can be taken out of order', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $room = Room::factory()->create(['number' => '108']);

    $this->patchJson("/api/rooms/{$room->id}", ['is_out_of_service' => true])
        ->assertOk()
        ->assertJsonPath('data.status_code.code', 'OOO');
});
