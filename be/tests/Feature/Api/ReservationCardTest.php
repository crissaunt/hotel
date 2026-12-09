<?php

use App\Enums\StaffRole;
use App\Models\Reservation;
use App\Models\RoomType;

beforeEach(fn () => property());

/** The individual reservation card (Fig. 2.1): every field on it is kept on the booking. */
function cardBooking(RoomType $type, array $overrides = []): array
{
    return array_replace_recursive([
        'guest' => ['first_name' => 'Ama', 'last_name' => 'Serwaa', 'phone' => '0917 555 0101', 'nationality' => 'Filipino', 'address' => '12 Mabini St, Makati City'],
        'room_type_id' => $type->id,
        'check_in' => '2026-11-25',
        'check_out' => '2026-11-27',
        'arrival_time' => '14:30',
        'nightly_rate' => 2400,
        'guest_type' => 'Balikbayan',
        'booker_name' => 'Liza Cruz',
        'booker_phone' => '0918 222 3344',
        'flight_number' => 'PR 103',
        'flight_origin' => 'San Francisco',
        'booking_source' => 'Fax',
        'payment_guarantee' => 'Company account',
        'guaranteed_by' => 'Company',
        'guarantee_account_number' => 'CA-0042',
        'discount_type' => 'Percentage',
        'discount_value' => 10,
        'discount_amount' => 480,
        'discount_reason' => 'Corporate agreement',
        'special_requests' => 'Room on a lower floor',
    ], $overrides);
}

test('the reservation card fields are saved with the booking', function () {
    $clerk = actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    cleanRoom('101', $type);

    $this->postJson('/api/reservations', cardBooking($type))
        ->assertCreated()
        ->assertJsonPath('data.guest.address', '12 Mabini St, Makati City')
        ->assertJsonPath('data.guest_type', 'Balikbayan')
        ->assertJsonPath('data.booker', ['name' => 'Liza Cruz', 'phone' => '0918 222 3344'])
        ->assertJsonPath('data.flight', ['number' => 'PR 103', 'origin' => 'San Francisco'])
        ->assertJsonPath('data.booking_source', 'Fax')
        ->assertJsonPath('data.guaranteed_by', 'Company')
        ->assertJsonPath('data.guarantee_account_number', 'CA-0042')
        ->assertJsonPath('data.discount', ['type' => 'Percentage', 'value' => '10.00', 'amount' => '480.00', 'reason' => 'Corporate agreement'])
        ->assertJsonPath('data.entered_by', $clerk->name)
        ->assertJsonPath('data.approved_by', $clerk->name)
        ->assertJsonPath('data.changes', []);
});

test('a guest type outside the card list is refused', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();

    $this->postJson('/api/reservations', cardBooking($type, ['guest_type' => 'Tourist']))
        ->assertUnprocessable()->assertJsonValidationErrors('guest_type');
});

test('a booking to be confirmed has no approver until its deposit confirms it', function () {
    $clerk = actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    cleanRoom('101', $type);

    $id = $this->postJson('/api/reservations', cardBooking($type, ['status' => 'Pending']))
        ->assertCreated()
        ->assertJsonPath('data.status', 'Pending')
        ->assertJsonPath('data.approved_by', null)
        ->json('data.id');

    $reservation = Reservation::query()->findOrFail($id);
    $reservation->update(['deposit_required' => '100.00']);
    openTill($clerk);
    $this->postJson("/api/reservations/{$id}/payments", ['window' => 'A', 'method' => 'Cash', 'amount' => 100])->assertCreated();

    $this->getJson("/api/reservations/{$id}")
        ->assertJsonPath('data.status', 'Confirmed')
        ->assertJsonPath('data.approved_by', $clerk->name);
});

test('amendments are logged with who noted them and when', function () {
    $this->travelTo('2026-11-23 10:00');
    $clerk = actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    cleanRoom('101', $type);
    $id = $this->postJson('/api/reservations', cardBooking($type))->assertCreated()->json('data.id');

    $this->patchJson("/api/reservations/{$id}", ['check_in' => '2026-11-26', 'check_out' => '2026-11-28'])->assertOk();
    $this->patchJson("/api/reservations/{$id}", ['check_in' => '2026-11-26', 'check_out' => '2026-11-29'])->assertOk();
    $this->putJson("/api/reservations/{$id}/nightly-rates", ['nights' => [['date' => '2026-11-27', 'amount' => 2600]]])->assertOk();
    $this->patchJson("/api/reservations/{$id}", ['flight_number' => 'PR 105', 'guest' => ['phone' => '0917 555 0199']])->assertOk();
    $this->postJson("/api/reservations/{$id}/cancel", ['reason' => 'Trip postponed'])->assertOk();

    $changes = $this->getJson("/api/reservations/{$id}")->assertOk()->json('data.changes');

    expect(collect($changes)->pluck('type')->all())->toBe(['Change of arrival date', 'Extension', 'Change of rate', 'Others', 'Cancellation'])
        ->and($changes[0]['detail'])->toBe('Arrival 25 Nov 2026 → 26 Nov 2026, departure 27 Nov 2026 → 28 Nov 2026')
        ->and($changes[1]['detail'])->toBe('Departure 28 Nov 2026 → 29 Nov 2026')
        ->and($changes[2]['detail'])->toBe('27 Nov 2026: 2,400.00 → 2,600.00')
        ->and($changes[3]['detail'])->toBe('Updated flight number, guest phone')
        ->and($changes[4]['detail'])->toBe('Trip postponed')
        ->and($changes[0]['noted_by'])->toBe($clerk->name)
        ->and($changes[0]['noted_at'])->toStartWith('2026-11-23');
});

test('moving a booking to a different room is logged, the first assignment is not', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    $first = cleanRoom('101', $type);
    $second = cleanRoom('102', $type);
    $id = $this->postJson('/api/reservations', cardBooking($type))->assertCreated()->json('data.id');

    $this->postJson("/api/reservations/{$id}/assign-room", ['room_id' => $first->id])->assertOk();
    $this->postJson("/api/reservations/{$id}/assign-room", ['room_id' => $second->id])->assertOk();

    $this->getJson("/api/reservations/{$id}")
        ->assertJsonCount(1, 'data.changes')
        ->assertJsonPath('data.changes.0.type', 'Change of room')
        ->assertJsonPath('data.changes.0.detail', 'Room 101 → 102');
});

test('an in-house extension and a room transfer are logged', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    $room = cleanRoom('101', $type);
    $other = cleanRoom('102', $type);
    $reservation = Reservation::factory()->forRoom($room)->create(['status' => 'In house', 'check_in' => '2026-11-23', 'check_out' => '2026-11-25']);

    $this->postJson("/api/reservations/{$reservation->id}/extend", ['nights' => 1])->assertOk();
    $this->postJson("/api/reservations/{$reservation->id}/room-transfer", ['room_id' => $other->id, 'reason' => 'Noisy aircon'])->assertOk();

    $this->getJson("/api/reservations/{$reservation->id}")
        ->assertJsonPath('data.changes.0.type', 'Extension')
        ->assertJsonPath('data.changes.0.detail', 'Departure 25 Nov 2026 → 26 Nov 2026')
        ->assertJsonPath('data.changes.1.type', 'Change of room')
        ->assertJsonPath('data.changes.1.detail', 'Room 101 → 102 (Noisy aircon)');
});

test('saving the booking with nothing changed adds no amendment', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    cleanRoom('101', $type);
    $id = $this->postJson('/api/reservations', cardBooking($type))->assertCreated()->json('data.id');
    Reservation::query()->whereKey($id)->update(['arrival_time' => '14:30:00']);

    $this->patchJson("/api/reservations/{$id}", [
        'arrival_time' => '14:30',
        'flight_number' => 'PR 103',
        'guest' => ['first_name' => 'Ama', 'phone' => '0917 555 0101'],
        'pre_arrival_room_blocked' => true,
    ])->assertOk();

    $this->getJson("/api/reservations/{$id}")->assertJsonPath('data.changes', []);
});
