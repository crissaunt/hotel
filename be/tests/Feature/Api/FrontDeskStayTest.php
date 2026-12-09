<?php

use App\Enums\ReservationStatus;
use App\Enums\StaffRole;
use App\Models\Reservation;
use App\Models\RoomType;

beforeEach(fn () => property());

/** A guest in house since yesterday, due to leave in three days. */
function inHouseStay(?RoomType $type = null, string $number = '101'): Reservation
{
    return Reservation::factory()->inHouse()->forRoom(cleanRoom($number, $type))->create(['check_in' => '2026-11-22', 'check_out' => '2026-11-26']);
}

test('an in-house stay is shortened and the change is logged', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $reservation = inHouseStay();

    $this->postJson("/api/reservations/{$reservation->id}/departure", ['check_out' => '2026-11-24'])
        ->assertOk()
        ->assertJsonPath('data.check_out', '2026-11-24');

    expect($reservation->amendments()->pluck('detail')->last())->toBe('Stay shortened. Departure 26 Nov 2026 → 24 Nov 2026');
});

test('a later departure extends the stay in the same room', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $reservation = inHouseStay();

    $this->postJson("/api/reservations/{$reservation->id}/departure", ['check_out' => '2026-11-28'])
        ->assertOk()
        ->assertJsonPath('data.check_out', '2026-11-28');
});

test('a stay cannot be extended into a night the room is sold', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    $reservation = inHouseStay($type);
    Reservation::factory()->forRoom($reservation->reservationRooms()->first()->room)->create(['check_in' => '2026-11-26', 'check_out' => '2026-11-28']);

    $this->postJson("/api/reservations/{$reservation->id}/departure", ['check_out' => '2026-11-27'])->assertUnprocessable();
});

test('leaving today is a check-out, not a shortened stay', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $reservation = inHouseStay();

    $this->postJson("/api/reservations/{$reservation->id}/departure", ['check_out' => '2026-11-23'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'To leave today, check the guest out. A shortened stay must end after today.');
});

test('only an in-house stay changes its departure here', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $reservation = Reservation::factory()->forRoom(cleanRoom())->create(['check_out' => '2026-11-26']);

    $this->postJson("/api/reservations/{$reservation->id}/departure", ['check_out' => '2026-11-25'])->assertUnprocessable();
});

test('a late check-out is arranged with its fee posted to the folio', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $reservation = inHouseStay();

    $this->postJson("/api/reservations/{$reservation->id}/late-checkout", ['time' => '15:00', 'fee' => 500])
        ->assertOk()
        ->assertJsonPath('data.late_checkout_time', '15:00');

    $charge = $reservation->folios()->first()->entries()->first();
    expect($charge)->description->toBe('Late check-out until 15:00')->amount->toBe('500.00')
        ->and($reservation->amendments()->pluck('detail')->last())->toBe('Late check-out until 15:00 on 26 Nov 2026. Fee 500.00 posted.');
});

test('a late check-out must be after the standard check-out time', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $reservation = inHouseStay();

    $this->postJson("/api/reservations/{$reservation->id}/late-checkout", ['time' => '11:00'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Standard check-out is 12:00. Choose a later time.');
});

test('a late check-out can be withdrawn', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $reservation = inHouseStay();
    $reservation->update(['late_checkout_time' => '14:00']);

    $this->postJson("/api/reservations/{$reservation->id}/late-checkout", ['time' => null])
        ->assertOk()
        ->assertJsonPath('data.late_checkout_time', null);
});

test('a message is taken for an in-house guest and marked delivered', function () {
    $clerk = actingAsStaff(StaffRole::FrontOffice);
    $reservation = inHouseStay();

    $id = $this->postJson("/api/reservations/{$reservation->id}/guest-messages", ['from_name' => 'Maria Santos', 'from_contact' => '0917 555 0101', 'message' => 'Please call back about dinner.'])
        ->assertCreated()
        ->assertJsonPath('data.taken_by', $clerk->name)
        ->assertJsonPath('data.delivered_at', null)
        ->json('data.id');

    $this->postJson("/api/guest-messages/{$id}/deliver")->assertOk()->assertJsonPath('data.delivered_at', fn ($value) => $value !== null);

    $this->getJson("/api/reservations/{$reservation->id}")->assertJsonPath('data.guest_messages.0.from_name', 'Maria Santos');
});

test('messages are not taken for a guest who is not in house', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $reservation = Reservation::factory()->forRoom(cleanRoom())->create(['status' => ReservationStatus::Confirmed]);

    $this->postJson("/api/reservations/{$reservation->id}/guest-messages", ['from_name' => 'A caller', 'message' => 'Hello'])->assertUnprocessable();
});

test('an early check-out is written to the booking history', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $reservation = Reservation::factory()->inHouse()->forRoom(cleanRoom())->create(['check_in' => '2026-11-23', 'check_out' => '2026-11-26', 'nightly_rate' => '0.00']);

    $this->postJson("/api/reservations/{$reservation->id}/check-out")->assertOk()->assertJsonPath('data.check_out', '2026-11-23');

    expect($reservation->amendments()->pluck('detail')->last())->toBe('Early check-out. Departure 26 Nov 2026 → 23 Nov 2026');
});
