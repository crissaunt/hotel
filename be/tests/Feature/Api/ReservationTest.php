<?php

use App\Enums\PaymentGuarantee;
use App\Enums\ReservationStatus;
use App\Enums\StaffRole;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\RoomRate;
use App\Models\RoomType;

beforeEach(fn () => property());

test('a reservation is created for a new guest', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    cleanRoom('101', $type);

    $this->postJson('/api/reservations', [
        'guest' => ['first_name' => 'Ama', 'last_name' => 'Serwaa', 'phone' => '0917 000 0000', 'nationality' => 'Filipino'],
        'room_type_id' => $type->id,
        'check_in' => '2026-11-24',
        'check_out' => '2026-11-26',
        'nightly_rate' => 242,
        'nightly_rates' => [['date' => '2026-11-25', 'amount' => 300]],
    ])
        ->assertCreated()
        ->assertJsonPath('data.guest.full_name', 'Ama Serwaa')
        ->assertJsonPath('data.nights', 2)
        ->assertJsonPath('data.room.nightly_rates.1.amount', '300.00');
});

test('a room type cannot be sold past its last room', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    $room = cleanRoom('101', $type);
    Reservation::factory()->forRoom($room)->create(['check_in' => '2026-11-24', 'check_out' => '2026-11-27']);

    $this->postJson('/api/reservations', [
        'guest' => ['first_name' => 'Kofi', 'last_name' => 'Mensah', 'phone' => '0917 000 0000', 'nationality' => 'Filipino'],
        'room_type_id' => $type->id,
        'check_in' => '2026-11-25',
        'check_out' => '2026-11-26',
        'nightly_rate' => 242,
    ])->assertUnprocessable()->assertJsonPath('message', "No {$type->name} rooms are left for those dates.");
});

test('a guaranteed booking cancelled inside the deadline is charged one night', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $this->travelTo('2026-11-23 18:00');
    $reservation = Reservation::factory()->guaranteedByCard()->forRoom(cleanRoom())->create(['check_in' => '2026-11-24', 'nightly_rate' => '423.50']);

    $this->postJson("/api/reservations/{$reservation->id}/cancel", ['reason' => 'Flight cancelled'])
        ->assertOk()
        ->assertJsonPath('data.status', 'Cancelled')
        ->assertJsonPath('policy_fee', '423.50');
});

test('a booking cancelled well before arrival is not charged', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $this->travelTo('2026-11-20 09:00');
    $reservation = Reservation::factory()->guaranteedByCard()->forRoom(cleanRoom())->create(['check_in' => '2026-11-24']);

    $this->postJson("/api/reservations/{$reservation->id}/cancel")->assertOk()->assertJsonPath('policy_fee', '0.00');
});

test('a no-show is charged only when the booking was guaranteed', function (?PaymentGuarantee $guarantee, string $fee) {
    actingAsStaff(StaffRole::FrontOffice);
    $reservation = Reservation::factory()->forRoom(cleanRoom())->create(['payment_guarantee' => $guarantee, 'nightly_rate' => '242.00']);

    $this->postJson("/api/reservations/{$reservation->id}/no-show")
        ->assertOk()
        ->assertJsonPath('data.status', ReservationStatus::NoShow->value)
        ->assertJsonPath('policy_fee', $fee);
})->with([
    'card guaranteed' => [PaymentGuarantee::CardPreAuthorized, '242.00'],
    'not guaranteed' => [null, '0.00'],
]);

test('posted nights cannot be repriced', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $reservation = Reservation::factory()->forRoom(cleanRoom())->create();

    $this->putJson("/api/reservations/{$reservation->id}/nightly-rates", ['nights' => [['date' => '2026-11-30', 'amount' => 100]]])
        ->assertUnprocessable()
        ->assertJsonPath('message', '2026-11-30 is not a night of this stay.');
});

test('special requests are saved apart from internal notes', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    cleanRoom('101', $type);

    $id = $this->postJson('/api/reservations', [
        'guest' => ['first_name' => 'Ama', 'last_name' => 'Serwaa', 'phone' => '0917 000 0000', 'nationality' => 'Filipino'],
        'room_type_id' => $type->id, 'check_in' => '2026-11-24', 'check_out' => '2026-11-26', 'nightly_rate' => 242,
        'special_requests' => 'Extra pillows, late check-in', 'internal_notes' => 'Repeat guest',
    ])->assertCreated()
        ->assertJsonPath('data.special_requests', 'Extra pillows, late check-in')
        ->assertJsonPath('data.internal_notes', 'Repeat guest')
        ->json('data.id');

    $this->patchJson("/api/reservations/{$id}", ['special_requests' => 'Baby cot'])
        ->assertOk()->assertJsonPath('data.special_requests', 'Baby cot');
});

test('older bookings return null special requests', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $reservation = Reservation::factory()->forRoom(cleanRoom())->create();

    $this->getJson("/api/reservations/{$reservation->id}")->assertOk()->assertJsonPath('data.special_requests', null);
});

test('special requests longer than 1000 characters are refused', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $reservation = Reservation::factory()->forRoom(cleanRoom())->create();

    $this->patchJson("/api/reservations/{$reservation->id}", ['special_requests' => str_repeat('a', 1001)])
        ->assertUnprocessable()->assertJsonValidationErrors('special_requests');
});

test('a public booking note becomes the special request', function () {
    $type = RoomType::factory()->create(['name' => 'Deluxe', 'max_occupancy' => 3]);
    cleanRoom('201', $type);
    $plan = RatePlan::query()->create(['name' => 'Best available', 'code' => RatePlan::BEST_AVAILABLE, 'is_active' => true]);
    RoomRate::query()->create(['room_type_id' => $type->id, 'rate_plan_id' => $plan->id, 'amount' => '423.50', 'currency' => 'PHP', 'valid_from' => '2026-01-01', 'valid_to' => '2027-12-31', 'is_active' => true]);

    $this->postJson('/api/public/reservations', [
        'room_type_id' => $type->id, 'check_in' => '2026-12-20', 'check_out' => '2026-12-22', 'adults' => 2,
        'guest' => ['first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => 'ana@example.com', 'phone' => '0917 000 0000'],
        'note' => 'Sea view please',
    ])->assertCreated();

    $reservation = Reservation::query()->latest('id')->first();
    expect($reservation->special_requests)->toBe('Sea view please')
        ->and($reservation->internal_notes)->toBeNull();
});

test('the pre-arrival checklist is saved on the booking', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $reservation = Reservation::factory()->forRoom(cleanRoom())->create(['check_in' => '2026-11-24']);

    $this->getJson("/api/reservations/{$reservation->id}")
        ->assertJsonPath('data.pre_arrival.room_blocked', false)
        ->assertJsonPath('data.pre_arrival.registration_prepared', false);

    $this->patchJson("/api/reservations/{$reservation->id}", ['pre_arrival_room_blocked' => true])
        ->assertOk()
        ->assertJsonPath('data.pre_arrival.room_blocked', true)
        ->assertJsonPath('data.pre_arrival.registration_prepared', false);
});
