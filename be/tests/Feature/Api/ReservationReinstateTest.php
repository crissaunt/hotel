<?php

use App\Enums\ReservationStatus;
use App\Enums\StaffRole;
use App\Models\Reservation;
use App\Models\RoomType;

beforeEach(fn () => property());

test('a cancelled booking is reinstated and keeps its free room', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $room = cleanRoom();
    $reservation = Reservation::factory()->forRoom($room)->create(['check_in' => '2026-11-25', 'check_out' => '2026-11-27']);
    $this->postJson("/api/reservations/{$reservation->id}/cancel", ['reason' => 'Guest request'])->assertOk();

    $this->postJson("/api/reservations/{$reservation->id}/reinstate")
        ->assertOk()
        ->assertJsonPath('data.status', ReservationStatus::Confirmed->value)
        ->assertJsonPath('data.cancellation_reason', null);

    expect($reservation->reservationRooms()->first())->room_id->toBe($room->id)->status->toBe('Reserved')
        ->and($reservation->amendments()->pluck('detail')->last())->toBe('Reinstated as Confirmed after cancellation (Guest request).');
});

test('a reinstated booking whose room was sold waits for a new room', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    $room = cleanRoom('101', $type);
    cleanRoom('102', $type);
    $reservation = Reservation::factory()->forRoom($room)->create(['status' => ReservationStatus::Cancelled, 'check_in' => '2026-11-25', 'check_out' => '2026-11-27']);
    Reservation::factory()->forRoom($room)->create(['check_in' => '2026-11-25', 'check_out' => '2026-11-26']);

    $this->postJson("/api/reservations/{$reservation->id}/reinstate")->assertOk();

    expect($reservation->reservationRooms()->first()->room_id)->toBeNull();
});

test('a booking cannot be reinstated when its room type is sold out', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    $room = cleanRoom('101', $type);
    $reservation = Reservation::factory()->forRoom($room)->create(['status' => ReservationStatus::NoShow, 'check_in' => '2026-11-23', 'check_out' => '2026-11-25']);
    Reservation::factory()->forRoom($room)->create(['check_in' => '2026-11-24', 'check_out' => '2026-11-26']);

    $this->postJson("/api/reservations/{$reservation->id}/reinstate")
        ->assertUnprocessable()
        ->assertJsonPath('message', "No {$type->name} rooms are free for these dates. Change the dates or keep the booking on the waitlist.");
});

test('a booking whose stay has passed cannot be reinstated', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $reservation = Reservation::factory()->forRoom(cleanRoom())->create(['status' => ReservationStatus::Cancelled, 'check_in' => '2026-11-20', 'check_out' => '2026-11-23']);

    $this->postJson("/api/reservations/{$reservation->id}/reinstate")->assertUnprocessable();
});

test('a waitlisted booking is confirmed once a room is free', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    cleanRoom('101', $type);
    $reservation = Reservation::factory()->forRoomType($type)->create(['status' => ReservationStatus::Waitlisted, 'check_in' => '2026-11-25', 'check_out' => '2026-11-27']);

    $this->postJson("/api/reservations/{$reservation->id}/reinstate")->assertOk()->assertJsonPath('data.status', ReservationStatus::Confirmed->value);

    expect($reservation->amendments()->pluck('detail')->last())->toBe('Confirmed from the waitlist as Confirmed.');
});

test('a booking with an unpaid deposit comes back pending', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $reservation = Reservation::factory()->forRoom(cleanRoom())->create(['status' => ReservationStatus::Waitlisted, 'deposit_required' => '500.00', 'check_in' => '2026-11-25', 'check_out' => '2026-11-27']);

    $this->postJson("/api/reservations/{$reservation->id}/reinstate")->assertOk()->assertJsonPath('data.status', ReservationStatus::Pending->value);
});

test('a waitlisted booking is cancelled without a fee', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $this->travelTo('2026-11-23 18:00');
    $reservation = Reservation::factory()->guaranteedByCard()->forRoom(cleanRoom())->create(['status' => ReservationStatus::Waitlisted, 'check_in' => '2026-11-24']);

    $this->postJson("/api/reservations/{$reservation->id}/cancel", ['reason' => 'Guest request'])
        ->assertOk()
        ->assertJsonPath('data.status', ReservationStatus::Cancelled->value)
        ->assertJsonPath('policy_fee', '0.00');
});

test('an in-house stay cannot be reinstated', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $reservation = Reservation::factory()->inHouse()->forRoom(cleanRoom())->create();

    $this->postJson("/api/reservations/{$reservation->id}/reinstate")->assertUnprocessable();
});

test('a no-show is written to the booking history', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $reservation = Reservation::factory()->forRoom(cleanRoom())->create();

    $this->postJson("/api/reservations/{$reservation->id}/no-show")->assertOk();

    expect($reservation->amendments()->pluck('detail')->last())->toBe('Marked no-show. No fee.');
});
