<?php

use App\Enums\StaffRole;
use App\Models\Guest;
use App\Models\Reservation;
use App\Models\RoomType;

beforeEach(fn () => property());

function procedureBooking(RoomType $type, array $overrides = []): array
{
    return array_replace_recursive([
        'guest' => ['first_name' => 'Ana', 'last_name' => 'Cruz', 'phone' => '0917 000 1111', 'nationality' => 'Filipino'],
        'room_type_id' => $type->id,
        'check_in' => '2026-11-25',
        'check_out' => '2026-11-27',
        'nightly_rate' => 2400,
    ], $overrides);
}

test('title and middle name are saved and shown', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    cleanRoom('101', $type);

    $this->postJson('/api/reservations', procedureBooking($type, ['guest' => ['title' => 'Ms.', 'first_name' => 'Ana', 'middle_name' => 'Reyes', 'last_name' => 'Cruz', 'phone' => '0917 000 1111']]))
        ->assertCreated()
        ->assertJsonPath('data.guest.title', 'Ms.')
        ->assertJsonPath('data.guest.middle_name', 'Reyes')
        ->assertJsonPath('data.guest.full_name', 'Ana Reyes Cruz');
});

test('an unknown title is refused', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();

    $this->postJson('/api/reservations', procedureBooking($type, ['guest' => ['title' => 'Sir', 'first_name' => 'Ana', 'last_name' => 'Cruz']]))
        ->assertUnprocessable()->assertJsonValidationErrors('guest.title');
});

test('a middle name does not split a returning guest', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    cleanRoom('101', $type);
    cleanRoom('102', $type);

    $this->postJson('/api/reservations', procedureBooking($type))->assertCreated();
    $this->postJson('/api/reservations', procedureBooking($type, ['guest' => ['first_name' => 'Ana', 'middle_name' => 'Reyes', 'last_name' => 'Cruz', 'phone' => '0917 000 1111']]))
        ->assertCreated();

    expect(Guest::query()->count())->toBe(1);
    expect(Guest::query()->firstOrFail()->middle_name)->toBe('Reyes');
});

test('transport mode and details are saved', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    cleanRoom('101', $type);

    $this->postJson('/api/reservations', procedureBooking($type, ['transport_mode' => 'Bus', 'transport_details' => 'Victory Liner from Baguio']))
        ->assertCreated()
        ->assertJsonPath('data.transport.mode', 'Bus')
        ->assertJsonPath('data.transport.details', 'Victory Liner from Baguio');
});

test('an unknown transport mode is refused', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();

    $this->postJson('/api/reservations', procedureBooking($type, ['transport_mode' => 'Boat']))
        ->assertUnprocessable()->assertJsonValidationErrors('transport_mode');
});

test('the booker name given at the desk is kept', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    cleanRoom('101', $type);

    $this->postJson('/api/reservations', procedureBooking($type, ['booker_name' => 'Liza Cruz']))
        ->assertCreated()
        ->assertJsonPath('data.booker.name', 'Liza Cruz');
});

test('a booking without a guarantee is stored as not guaranteed', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    cleanRoom('101', $type);

    $this->postJson('/api/reservations', procedureBooking($type))
        ->assertCreated()
        ->assertJsonPath('data.payment_guarantee', 'Not required')
        ->assertJsonPath('data.guaranteed', false);
});

test('no guarantee clears who guarantees it', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();

    $this->postJson('/api/reservations', procedureBooking($type, ['payment_guarantee' => 'Not required', 'guaranteed_by' => 'Company', 'guarantee_account_number' => 'CA-1']))
        ->assertUnprocessable()->assertJsonValidationErrors(['guaranteed_by', 'guarantee_account_number']);
});

test('a guaranteed booking says how', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    cleanRoom('101', $type);

    $this->postJson('/api/reservations', procedureBooking($type, ['payment_guarantee' => 'Card pre-authorized']))
        ->assertCreated()
        ->assertJsonPath('data.payment_guarantee', 'Card pre-authorized')
        ->assertJsonPath('data.guaranteed', true);
});

test('a full room type can be waitlisted, and the waitlisted guest holds no room', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $deluxe = RoomType::factory()->create(['name' => 'Deluxe']);
    cleanRoom('101', $deluxe);
    $this->postJson('/api/reservations', procedureBooking($deluxe))->assertCreated();

    $waitlisted = $this->postJson('/api/reservations', procedureBooking($deluxe, ['status' => 'Waitlisted', 'guest' => ['first_name' => 'Ben', 'last_name' => 'Reyes', 'phone' => '0918 000 2222']]))
        ->assertCreated()
        ->assertJsonPath('data.status', 'Waitlisted');

    $reservation = Reservation::query()->findOrFail($waitlisted->json('data.id'));
    expect($reservation->reservationRooms()->first()->room_id)->toBeNull();

    $this->postJson('/api/reservations', procedureBooking($deluxe, ['guest' => ['first_name' => 'Cy', 'last_name' => 'Dela Cruz', 'phone' => '0919 000 3333']]))
        ->assertStatus(422)
        ->assertJsonPath('message', 'No Deluxe rooms are left for those dates.');

    $standard = RoomType::factory()->create(['name' => 'Standard']);
    cleanRoom('201', $standard);
    $this->postJson('/api/reservations', procedureBooking($standard, ['guest' => ['first_name' => 'Cy', 'last_name' => 'Dela Cruz', 'phone' => '0919 000 3333']]))
        ->assertCreated();
});

test('a free upgrade keeps the requested rate and records where the guest asked for', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $deluxe = RoomType::factory()->create(['name' => 'Deluxe']);
    $suite = RoomType::factory()->create(['name' => 'Suite']);
    cleanRoom('301', $suite);

    $this->postJson('/api/reservations', procedureBooking($suite, ['nightly_rate' => 2400, 'upgraded_from_room_type_id' => $deluxe->id, 'upgrade_charged' => false]))
        ->assertCreated()
        ->assertJsonPath('data.upgrade', ['from' => 'Deluxe', 'charged' => false]);

    expect((float) Reservation::query()->firstOrFail()->nightly_rate)->toBe(2400.0);
});

test('the group reference is saved', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    cleanRoom('101', $type);

    $this->postJson('/api/reservations', procedureBooking($type, ['group_reference' => 'ACME-DEC']))
        ->assertCreated()
        ->assertJsonPath('data.group_reference', 'ACME-DEC');
});

test('phone and nationality are required by the backend', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();

    $this->postJson('/api/reservations', procedureBooking($type, ['guest' => ['first_name' => 'Ana', 'last_name' => 'Cruz', 'phone' => '', 'nationality' => '']]))
        ->assertUnprocessable()->assertJsonValidationErrors(['guest.phone', 'guest.nationality']);
});

test('a foreign guest must give passport details', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();

    $this->postJson('/api/reservations', procedureBooking($type, ['guest' => ['first_name' => 'Ana', 'last_name' => 'Cruz', 'phone' => '0917 000 1111', 'nationality' => 'Japanese', 'is_foreign' => true]]))
        ->assertUnprocessable()->assertJsonValidationErrors(['guest.country_of_origin', 'guest.passport_number', 'guest.passport_issued_at', 'guest.next_destination']);
});

test('landline and passport details are saved for a foreign guest', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    cleanRoom('101', $type);

    $this->postJson('/api/reservations', procedureBooking($type, ['guest' => ['first_name' => 'Ana', 'last_name' => 'Cruz', 'phone' => '0917 000 1111', 'landline' => '02 8123 4567', 'nationality' => 'Japanese', 'is_foreign' => true, 'country_of_origin' => 'Japan', 'passport_number' => 'PP1234567', 'passport_issued_at' => '2024-05-01', 'next_destination' => 'Cebu']]))
        ->assertCreated()
        ->assertJsonPath('data.guest.landline', '02 8123 4567')
        ->assertJsonPath('data.guest.passport_number', 'PP1234567')
        ->assertJsonPath('data.guest.passport_issued_at', '2024-05-01');
});
