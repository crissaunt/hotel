<?php

use App\Enums\StaffRole;
use App\Models\Reservation;
use App\Services\RoomAvailability;
use Carbon\CarbonImmutable;

beforeEach(fn () => property());

test('a block over an assigned stay lists the affected bookings', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $room = cleanRoom('104');
    Reservation::factory()->forRoom($room)->create(['confirmation_number' => 'RES-0915', 'check_in' => '2026-11-23', 'check_out' => '2026-11-25']);

    $this->postJson("/api/rooms/{$room->id}/blocks", [
        'kind' => 'Out of order', 'starts_on' => '2026-11-24', 'ends_on' => '2026-11-26', 'reason' => 'Burst pipe',
    ])
        ->assertCreated()
        ->assertJsonPath('data.room_id', $room->id)
        ->assertJsonPath('data.kind', 'Out of order')
        ->assertJsonPath('affected_reservations', ['RES-0915']);
});

test('a block must end after it starts', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $room = cleanRoom('104');

    $this->postJson("/api/rooms/{$room->id}/blocks", [
        'kind' => 'Out of service', 'starts_on' => '2026-11-24', 'ends_on' => '2026-11-24', 'reason' => 'Repaint',
    ])->assertUnprocessable()->assertJsonValidationErrors('ends_on');
});

test('a released block frees the room again', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $room = cleanRoom('104');
    $availability = app(RoomAvailability::class);
    $in = CarbonImmutable::parse('2026-11-24');
    $out = CarbonImmutable::parse('2026-11-26');

    $blockId = $this->postJson("/api/rooms/{$room->id}/blocks", [
        'kind' => 'Out of service', 'starts_on' => '2026-11-24', 'ends_on' => '2026-11-26', 'reason' => 'Repaint',
    ])->assertCreated()->json('data.id');

    expect($availability->freeRooms($in, $out)->pluck('id')->all())->not->toContain($room->id);

    $this->postJson("/api/room-blocks/{$blockId}/release")
        ->assertOk()
        ->assertJsonPath('data.id', $blockId);

    expect($availability->freeRooms($in, $out)->pluck('id')->all())->toContain($room->id);
});

// RoomStatusTest/AccessControlTest: Housekeeping CAN PATCH rooms/{room} (update-room-status); Cashier cannot.
test('housekeeping staff can create blocks because they can update room status, but restaurant staff cannot', function () {
    $room = cleanRoom('104');
    $body = ['kind' => 'Out of service', 'starts_on' => '2026-11-24', 'ends_on' => '2026-11-26', 'reason' => 'Deep clean'];

    actingAsStaff(StaffRole::Housekeeping);
    $this->postJson("/api/rooms/{$room->id}/blocks", $body)->assertCreated();

    actingAsStaff(StaffRole::Restaurant);
    $this->postJson("/api/rooms/{$room->id}/blocks", $body)->assertForbidden();
});

test('an out-of-order block in force today shows on the room board as OOO', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $room = cleanRoom('104');
    $this->postJson("/api/rooms/{$room->id}/blocks", ['kind' => 'Out of order', 'starts_on' => '2026-11-23', 'ends_on' => '2026-11-25', 'reason' => 'Burst pipe'])->assertCreated();

    $this->getJson('/api/rooms')->assertJsonPath('data.0.status_code.code', 'OOO');
});

test('an out-of-service block shows as OOS, and a future block leaves today alone', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $now = cleanRoom('104');
    $later = cleanRoom('105');
    $this->postJson("/api/rooms/{$now->id}/blocks", ['kind' => 'Out of service', 'starts_on' => '2026-11-23', 'ends_on' => '2026-11-24', 'reason' => 'Repaint'])->assertCreated();
    $this->postJson("/api/rooms/{$later->id}/blocks", ['kind' => 'Out of order', 'starts_on' => '2026-11-26', 'ends_on' => '2026-11-28', 'reason' => 'New carpet'])->assertCreated();

    $codes = collect($this->getJson('/api/rooms')->json('data'))->pluck('status_code.code', 'number');
    expect($codes['104'])->toBe('OOS')->and($codes['105'])->toBe('VC');
});

test('a room with a guest in house cannot be blocked out of order from today', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $room = cleanRoom('104');
    Reservation::factory()->inHouse()->forRoom($room)->create();

    $this->postJson("/api/rooms/{$room->id}/blocks", ['kind' => 'Out of order', 'starts_on' => '2026-11-23', 'ends_on' => '2026-11-25', 'reason' => 'Leak'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Room 104 has a guest checked in. Move the guest to another room before taking it Out of order.');
    $this->postJson("/api/rooms/{$room->id}/blocks", ['kind' => 'Out of order', 'starts_on' => '2026-11-26', 'ends_on' => '2026-11-27', 'reason' => 'Leak, after departure'])->assertCreated();
});
