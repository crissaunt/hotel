<?php

use App\Enums\FolioWindow;
use App\Enums\HousekeepingStatus;
use App\Enums\InvoiceStatus;
use App\Enums\Occupancy;
use App\Enums\ReservationStatus;
use App\Enums\StaffRole;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\Room;
use App\Services\FolioCalculator;

beforeEach(fn () => property());

function checkInPayload(array $overrides = []): array
{
    return [
        'identity_type' => 'Passport',
        'identity_reference' => 'P1234567',
        'identity_verified' => true,
        'key_issued' => true,
        'payment_guarantee' => 'Card pre-authorized',
        'guarantee_reference' => 'AUTH-1',
        ...$overrides,
    ];
}

test('a guest is checked in to a vacant clean room', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $room = cleanRoom();
    $reservation = Reservation::factory()->forRoom($room)->create();

    $this->postJson("/api/reservations/{$reservation->id}/check-in", checkInPayload())
        ->assertOk()
        ->assertJsonPath('data.status', 'In house');

    expect($room->fresh()->housekeeping_occupancy)->toBe(Occupancy::Occupied)
        ->and($reservation->fresh()->checkInRecord->identity_verified)->toBeTrue();
});

test('check-in is refused for a dirty room', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $room = Room::factory()->dirty()->create(['number' => '103']);
    $reservation = Reservation::factory()->forRoom($room)->create();

    $this->postJson("/api/reservations/{$reservation->id}/check-in", checkInPayload())
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Room 103 is Vacant dirty. Only a vacant clean room can be given to an arriving guest.');
});

test('check-in needs verified ID and a card reference', function (array $payload, string $message) {
    actingAsStaff(StaffRole::FrontOffice);
    $reservation = Reservation::factory()->forRoom(cleanRoom())->create();

    $this->postJson("/api/reservations/{$reservation->id}/check-in", checkInPayload($payload))
        ->assertUnprocessable()
        ->assertJsonPath('message', $message);
})->with([
    'ID not verified' => [['identity_verified' => false], 'Verify the guest’s ID before check-in.'],
    'card without reference' => [['guarantee_reference' => null], 'Enter the card pre-authorisation reference.'],
]);

test('a company guest settles window A and the company balance moves to the city ledger', function () {
    $desk = actingAsStaff(StaffRole::FrontOffice);
    $company = Company::factory()->create(['name' => 'Volta Logistics']);
    $room = cleanRoom('202');
    $reservation = Reservation::factory()->inHouse()->billedToCompany($company)->forRoom($room)->create(['balance_on_account_approved' => true, 'payment_guarantee' => 'Company account']);
    $reservation->folioFor(FolioWindow::Company)->entries()->create([
        'entry_type' => 'room', 'status' => 'Posted', 'description' => 'Room night', 'category' => 'Room',
        'amount' => '423.50', 'entry_date' => '2026-11-22', 'posted_at' => now(),
    ]);
    $this->postJson("/api/reservations/{$reservation->id}/charges", ['description' => 'Restaurant - Dinner', 'amount' => 850])
        ->assertCreated();

    $this->postJson("/api/reservations/{$reservation->id}/check-out")
        ->assertUnprocessable()
        ->assertJsonPath('context.window', 'A')
        ->assertJsonPath('context.balance', '1028.50');

    $guestFolio = $reservation->folios()->where('window', 'A')->first();
    $this->postJson("/api/folios/{$guestFolio->id}/payments", ['method' => 'Card', 'amount' => '1028.50'])->assertCreated();

    $this->postJson("/api/reservations/{$reservation->id}/check-out")
        ->assertOk()
        ->assertJsonPath('data.status', ReservationStatus::CheckedOut->value);

    $invoice = Invoice::query()->sole();
    expect($invoice->company_id)->toBe($company->id)
        ->and($invoice->total_amount)->toBe('512.44')
        ->and($invoice->status)->toBe(InvoiceStatus::Open)
        ->and($invoice->due_date->toDateString())->toBe('2026-12-23')
        ->and($room->fresh()->housekeeping_status)->toBe(HousekeepingStatus::Dirty);
});

test('a company balance cannot be left unpaid without approval', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $reservation = Reservation::factory()->inHouse()->billedToCompany()->forRoom(cleanRoom())->create(['balance_on_account_approved' => false]);
    $reservation->folioFor(FolioWindow::Company)->entries()->create([
        'entry_type' => 'room', 'status' => 'Posted', 'description' => 'Room night', 'category' => 'Room',
        'amount' => '100.00', 'entry_date' => '2026-11-22', 'posted_at' => now(),
    ]);

    $this->postJson("/api/reservations/{$reservation->id}/check-out")
        ->assertUnprocessable()
        ->assertJsonPath('context.window', 'B');
});

test('an in-house guest can move to another vacant clean room', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $from = cleanRoom('101');
    $to = cleanRoom('105');
    $from->update(['housekeeping_occupancy' => Occupancy::Occupied]);
    $reservation = Reservation::factory()->inHouse()->forRoom($from)->create();

    $this->postJson("/api/reservations/{$reservation->id}/room-transfer", ['room_id' => $to->id, 'reason' => 'Air conditioning fault'])
        ->assertOk()
        ->assertJsonPath('data.room.number', '105');

    expect($from->fresh()->housekeeping_status)->toBe(HousekeepingStatus::Dirty)
        ->and($reservation->roomTransfers()->count())->toBe(1);
});

test('an unused deposit is refunded at checkout the way it was paid', function () {
    $desk = actingAsStaff(StaffRole::FrontOffice);
    $till = openTill($desk);
    $reservation = Reservation::factory()->inHouse()->forRoom(cleanRoom())->create();
    $this->postJson("/api/reservations/{$reservation->id}/payments", ['method' => 'Cash', 'amount' => 500])->assertCreated();
    $this->postJson("/api/reservations/{$reservation->id}/charges", ['description' => 'Minibar', 'amount' => 100])->assertCreated();

    $this->postJson("/api/reservations/{$reservation->id}/check-out")->assertOk();

    $folio = $reservation->folios()->first();
    $refund = $folio->payments()->where('amount', '<', 0)->first();
    expect($refund->amount)->toBe('-379.00')
        ->and($refund->till_session_id)->toBe($till->id)
        ->and(app(FolioCalculator::class)->summarize($folio)['credit'])->toBe('0.00');
});

test('an early departure ends the stay on the business date', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $reservation = Reservation::factory()->inHouse()->billedToCompany()->forRoom(cleanRoom())->create(['check_in' => '2026-11-22', 'check_out' => '2026-11-26']);
    $reservation->update(['payment_guarantee' => 'Company account', 'balance_on_account_approved' => true]);

    $this->postJson("/api/reservations/{$reservation->id}/check-out")->assertOk();

    expect($reservation->fresh()->check_out->toDateString())->toBe('2026-11-23');
});

test('a room of another type needs an upgrade reason', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $reservation = Reservation::factory()->forRoom(cleanRoom('101'))->create();
    $deluxe = cleanRoom('201');

    $this->postJson("/api/reservations/{$reservation->id}/assign-room", ['room_id' => $deluxe->id])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Room 201 is a different room type from the one booked. Give a reason for the upgrade.');
});

test('an upgrade moves the booking to the new room type and keeps the booked rate', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $reservation = Reservation::factory()->forRoom(cleanRoom('101'))->create();
    $bookedRate = $reservation->reservationRooms()->first()->nightly_rate;
    $deluxe = cleanRoom('201');

    $this->postJson("/api/reservations/{$reservation->id}/assign-room", ['room_id' => $deluxe->id, 'upgrade_reason' => 'Complimentary upgrade'])
        ->assertOk();

    $reservationRoom = $reservation->reservationRooms()->first();
    expect($reservationRoom->room_id)->toBe($deluxe->id)
        ->and($reservationRoom->room_type_id)->toBe($deluxe->room_type_id)
        ->and($reservationRoom->nightly_rate)->toBe($bookedRate)
        ->and($reservationRoom->assignment_method)->toBe('Upgrade')
        ->and($reservation->fresh()->internal_notes)->toContain('Complimentary upgrade');
});

test('a room cannot be named on a booking for a later arrival', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $room = cleanRoom();

    $this->postJson('/api/reservations', [
        'guest' => ['first_name' => 'Ana', 'last_name' => 'Cruz', 'phone' => '0917 000 0000', 'nationality' => 'Filipino'],
        'room_type_id' => $room->room_type_id,
        'room_id' => $room->id,
        'check_in' => '2026-11-30',
        'check_out' => '2026-12-01',
    ])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Rooms are chosen at check-in. Book the stay without a room.');
});

test('a walk-in can name its room because the stay starts on the business date', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $room = cleanRoom();

    $this->postJson('/api/reservations', [
        'guest' => ['first_name' => 'Ben', 'last_name' => 'Reyes', 'phone' => '0917 000 0000', 'nationality' => 'Filipino'],
        'room_type_id' => $room->room_type_id,
        'room_id' => $room->id,
        'check_in' => '2026-11-23',
        'check_out' => '2026-11-24',
        'booking_source' => 'Walk-in',
        'nightly_rate' => 2500,
    ])->assertCreated();
});
