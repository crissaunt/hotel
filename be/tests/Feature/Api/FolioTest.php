<?php

use App\Enums\FolioWindow;
use App\Enums\StaffRole;
use App\Models\FolioEntry;
use App\Models\Reservation;

beforeEach(fn () => property());

test('routing sends each charge to the right window', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $reservation = Reservation::factory()->inHouse()->billedToCompany()->forRoom(cleanRoom())->create(['routing' => ['Room' => 'B', 'Parking' => 'B', 'Laundry' => 'A']]);

    $this->postJson("/api/reservations/{$reservation->id}/charges", ['description' => 'Valet parking', 'amount' => 150])
        ->assertCreated()->assertJsonPath('data.category', 'Parking');
    $this->postJson("/api/reservations/{$reservation->id}/charges", ['description' => 'Laundry', 'amount' => 80])
        ->assertCreated();

    $folios = $this->getJson("/api/reservations/{$reservation->id}/folios")->assertOk()->json('data');
    expect(collect($folios)->firstWhere('window', 'B')['summary']['subtotal'])->toBe('150.00')
        ->and(collect($folios)->firstWhere('window', 'A')['summary']['subtotal'])->toBe('80.00');
});

test('a guest with no guarantee cannot sign charges beyond their deposit', function () {
    $desk = actingAsStaff(StaffRole::FrontOffice);
    openTill($desk);
    $reservation = Reservation::factory()->forRoom(cleanRoom())->create(['status' => 'In house']);

    $this->postJson("/api/reservations/{$reservation->id}/charges", ['description' => 'Minibar', 'amount' => 100])
        ->assertUnprocessable()
        ->assertJsonPath('context.required', '121.00');

    $folio = $reservation->folioFor(FolioWindow::Guest);
    $this->postJson("/api/folios/{$folio->id}/payments", ['method' => 'Cash', 'amount' => 200])->assertCreated();

    $this->postJson("/api/reservations/{$reservation->id}/charges", ['description' => 'Minibar', 'amount' => 100])->assertCreated();
});

test('only front office can void a charge, and the line is kept', function () {
    $reservation = Reservation::factory()->inHouse()->forRoom(cleanRoom())->create();
    $entry = $reservation->folioFor(FolioWindow::Guest)->entries()->create([
        'entry_type' => 'charge', 'status' => 'Posted', 'description' => 'Minibar', 'category' => 'Food & beverage',
        'amount' => '50.00', 'entry_date' => '2026-11-23', 'posted_at' => now(),
    ]);

    actingAsStaff(StaffRole::Restaurant);
    $this->postJson("/api/folio-entries/{$entry->id}/void", ['reason' => 'Posted twice'])->assertForbidden();

    actingAsStaff(StaffRole::FrontOffice);
    $this->postJson("/api/folio-entries/{$entry->id}/void", ['reason' => 'Posted twice'])
        ->assertOk()->assertJsonPath('data.status', 'Voided')->assertJsonPath('data.void_reason', 'Posted twice');
    expect(FolioEntry::query()->count())->toBe(1);
});

test('part of a charge can be split onto the company window', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $reservation = Reservation::factory()->inHouse()->billedToCompany()->forRoom(cleanRoom())->create();
    $entry = $reservation->folioFor(FolioWindow::Guest)->entries()->create([
        'entry_type' => 'charge', 'status' => 'Posted', 'description' => 'Restaurant - Dinner', 'category' => 'Food & beverage',
        'amount' => '300.00', 'entry_date' => '2026-11-23', 'posted_at' => now(),
    ]);
    $companyFolio = $reservation->folioFor(FolioWindow::Company);

    $this->postJson("/api/folio-entries/{$entry->id}/move", ['folio_id' => $companyFolio->id, 'amount' => 200, 'reason' => 'Business dinner share'])
        ->assertCreated()->assertJsonPath('data.amount', '200.00');

    expect($entry->fresh()->status->value)->toBe('Moved')
        ->and($reservation->folioFor(FolioWindow::Guest)->entries()->active()->sum('amount'))->toEqual(100)
        ->and($companyFolio->entries()->active()->sum('amount'))->toEqual(200);
});

test('a refund pays money back out of the window and leaves the till', function () {
    $desk = actingAsStaff(StaffRole::FrontOffice);
    openTill($desk);
    $reservation = Reservation::factory()->inHouse()->forRoom(cleanRoom())->create();
    $folio = $reservation->folioFor(FolioWindow::Guest);
    $this->postJson("/api/folios/{$folio->id}/payments", ['method' => 'Cash', 'amount' => 300])->assertCreated();

    $this->postJson("/api/folios/{$folio->id}/refunds", ['method' => 'Cash', 'amount' => 120, 'reference' => 'Overpaid at checkout'])
        ->assertCreated()
        ->assertJsonPath('data.amount', '-120.00')
        ->assertJsonPath('data.reference', 'Overpaid at checkout');

    expect($folio->payments()->sum('amount'))->toEqual(180.0);
});

test('a refund cannot exceed what the window has taken', function () {
    $desk = actingAsStaff(StaffRole::FrontOffice);
    openTill($desk);
    $reservation = Reservation::factory()->inHouse()->forRoom(cleanRoom())->create();
    $folio = $reservation->folioFor(FolioWindow::Guest);
    $this->postJson("/api/folios/{$folio->id}/payments", ['method' => 'Cash', 'amount' => 50])->assertCreated();

    $this->postJson("/api/folios/{$folio->id}/refunds", ['method' => 'Cash', 'amount' => 80, 'reference' => 'Too much'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'A refund cannot be more than the 50.00 this window has taken.');
});

test('a refund needs a reason', function () {
    $desk = actingAsStaff(StaffRole::FrontOffice);
    openTill($desk);
    $reservation = Reservation::factory()->inHouse()->forRoom(cleanRoom())->create();
    $folio = $reservation->folioFor(FolioWindow::Guest);
    $this->postJson("/api/folios/{$folio->id}/payments", ['method' => 'Cash', 'amount' => 50])->assertCreated();

    $this->postJson("/api/folios/{$folio->id}/refunds", ['method' => 'Cash', 'amount' => 10, 'reference' => '  '])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Give a reason for the refund.');
});

test('housekeeping cannot refund money', function () {
    actingAsStaff(StaffRole::Housekeeping);
    $reservation = Reservation::factory()->inHouse()->forRoom(cleanRoom())->create();
    $folio = $reservation->folioFor(FolioWindow::Guest);

    $this->postJson("/api/folios/{$folio->id}/refunds", ['method' => 'Cash', 'amount' => 10, 'reference' => 'x'])->assertForbidden();
});
