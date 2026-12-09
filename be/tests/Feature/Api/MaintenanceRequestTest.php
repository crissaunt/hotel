<?php

use App\Enums\StaffRole;
use App\Models\MaintenanceRequest;
use App\Models\Reservation;

beforeEach(fn () => property());

/** The combined status code the Rooms board shows for a room number. */
function roomCodeFor(string $number): ?string
{
    return collect(test()->getJson('/api/rooms')->json('data'))->firstWhere('number', $number)['status_code']['code'] ?? null;
}

test('the desk reports a problem that takes a vacant room out of service', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $room = cleanRoom('201');

    $this->postJson('/api/maintenance-requests', [
        'room_id' => $room->id,
        'category' => 'Plumbing',
        'priority' => 'High',
        'description' => 'Water leaking from the bathroom ceiling.',
        'blocks_room' => true,
    ])->assertCreated()
        ->assertJsonPath('data.request_number', 'MR-000001')
        ->assertJsonPath('data.status', 'Reported');

    expect(roomCodeFor('201'))->toBe('OOS');
});

test('a problem in an occupied room can leave the guest room in service', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $room = cleanRoom('202');
    Reservation::factory()->inHouse()->forRoom($room)->create();

    $this->postJson('/api/maintenance-requests', [
        'room_id' => $room->id,
        'category' => 'General',
        'priority' => 'Low',
        'description' => 'Television remote is missing a button.',
        'blocks_room' => false,
    ])->assertCreated();

    expect(roomCodeFor('202'))->not->toBe('OOS');
});

test('a report needs a room or an area, but not both', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $room = cleanRoom('203');
    $body = ['category' => 'General', 'priority' => 'Normal', 'description' => 'Lobby light flickers.', 'blocks_room' => false];

    $this->postJson('/api/maintenance-requests', $body)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['room_id']);

    $this->postJson('/api/maintenance-requests', $body + ['room_id' => $room->id, 'area_name' => 'Lobby'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['room_id']);
});

test('front office cannot change a request but housekeeping can complete it', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $room = cleanRoom('204');
    $id = $this->postJson('/api/maintenance-requests', [
        'room_id' => $room->id, 'category' => 'HVAC', 'priority' => 'High',
        'description' => 'Air conditioner not cooling.', 'blocks_room' => true,
    ])->json('data.id');

    $this->patchJson("/api/maintenance-requests/{$id}", ['status' => 'Completed'])->assertForbidden();

    actingAsStaff(StaffRole::Housekeeping);
    $this->patchJson("/api/maintenance-requests/{$id}", ['status' => 'Completed'])
        ->assertOk()
        ->assertJsonPath('data.status', 'Completed');

    expect(MaintenanceRequest::find($id)->completed_at)->not->toBeNull();
    expect(roomCodeFor('204'))->not->toBe('OOS');
});

test('restaurant staff cannot see maintenance requests', function () {
    actingAsStaff(StaffRole::Restaurant);

    $this->getJson('/api/maintenance-requests')->assertForbidden();
});
