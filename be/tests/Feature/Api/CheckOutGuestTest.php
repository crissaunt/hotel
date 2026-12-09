<?php

use App\Enums\FolioEntryType;
use App\Enums\FolioWindow;
use App\Enums\StaffRole;
use App\Models\FolioEntry;
use App\Models\PropertySetting;
use App\Models\Reservation;

beforeEach(fn () => property());

/** An in-house stay at a 3,500 rate, with the business date set to the given day. */
function overnightStay(string $checkIn, string $checkOut, string $businessDate): Reservation
{
    PropertySetting::query()->update(['business_date' => $businessDate]);

    return Reservation::factory()->inHouse()->forRoom(cleanRoom())->create([
        'check_in' => $checkIn, 'check_out' => $checkOut, 'nightly_rate' => '3500.00',
    ]);
}

function roomLines(): array
{
    return FolioEntry::query()->where('entry_type', FolioEntryType::Room)->orderBy('entry_date')->pluck('amount')->all();
}

test('an unaudited night is billed at its rate before checkout', function () {
    $desk = actingAsStaff(StaffRole::FrontOffice);
    openTill($desk);
    $reservation = overnightStay('2026-11-26', '2026-11-28', '2026-11-28');
    $this->postJson("/api/reservations/{$reservation->id}/payments", ['method' => 'Cash', 'amount' => 10000])->assertCreated();

    $this->postJson("/api/reservations/{$reservation->id}/check-out")->assertOk();

    expect(roomLines())->toBe(['3500.00', '3500.00']);
});

test('a night night audit already posted is not billed twice', function () {
    $desk = actingAsStaff(StaffRole::FrontOffice);
    openTill($desk);
    $reservation = overnightStay('2026-11-26', '2026-11-28', '2026-11-28');
    // Checkout bills the unaudited night 27 Nov, which the guest can only prepay if the stay is not guaranteed.
    $reservation->update(['payment_guarantee' => 'Not required']);
    $reservation->folioFor(FolioWindow::Guest)->entries()->create([
        'entry_type' => 'room', 'status' => 'Posted', 'description' => 'Room charge · night of 26 Nov 2026', 'category' => 'Room',
        'reference' => "NA-2026-11-26-{$reservation->reservationRooms()->value('id')}", 'amount' => '3500.00',
        'entry_date' => '2026-11-26', 'posted_at' => now(),
    ]);
    $this->postJson("/api/reservations/{$reservation->id}/payments", ['method' => 'Cash', 'amount' => 8470])->assertCreated();

    $this->postJson("/api/reservations/{$reservation->id}/check-out")->assertOk();

    expect(FolioEntry::query()->where('reference', 'like', 'CO-%')->count())->toBe(1)
        ->and(roomLines())->toBe(['3500.00', '3500.00']);
});

test('a same-day departure charges no room night', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $reservation = overnightStay('2026-11-28', '2026-11-29', '2026-11-28');

    $this->postJson("/api/reservations/{$reservation->id}/check-out")->assertOk();

    expect(roomLines())->toBe([]);
});

test('a company-routed room night is billed to the company window', function () {
    actingAsStaff(StaffRole::FrontOffice);
    PropertySetting::query()->update(['business_date' => '2026-11-28']);
    $reservation = Reservation::factory()->inHouse()->billedToCompany()->forRoom(cleanRoom())->create([
        'check_in' => '2026-11-26', 'check_out' => '2026-11-28', 'nightly_rate' => '3500.00',
        'balance_on_account_approved' => true, 'payment_guarantee' => 'Company account',
    ]);

    $this->postJson("/api/reservations/{$reservation->id}/check-out")->assertOk();

    expect($reservation->folioFor(FolioWindow::Company)->entries()->where('entry_type', FolioEntryType::Room)->count())->toBe(2)
        ->and($reservation->folioFor(FolioWindow::Guest)->entries()->where('entry_type', FolioEntryType::Room)->count())->toBe(0);
});
