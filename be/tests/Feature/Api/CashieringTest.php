<?php

use App\Enums\FolioWindow;
use App\Enums\StaffRole;
use App\Models\Reservation;
use App\Models\TillSession;

beforeEach(fn () => property());

test('cash automatically opens a till when the cashier has none', function () {
    $cashier = actingAsStaff(StaffRole::FrontOffice);
    $folio = Reservation::factory()->inHouse()->forRoom(cleanRoom())->create()->folioFor(FolioWindow::Guest);

    $payment = $this->postJson("/api/folios/{$folio->id}/payments", ['method' => 'Cash', 'amount' => 100])
        ->assertCreated()
        ->assertJsonPath('data.amount', '100.00');

    $till = TillSession::query()->findOrFail($payment->json('data.till_session_id'));
    expect($till->opened_by)->toBe($cashier->id)
        ->and($till->status->value)->toBe('Open')
        ->and($till->opening_amount)->toBe('2000.00');

    $this->postJson("/api/folios/{$folio->id}/payments", ['method' => 'Card', 'amount' => 100])->assertCreated();
});

test('a cashier works one till at a time', function () {
    actingAsStaff(StaffRole::FrontOffice);

    $this->postJson('/api/tills', ['name' => 'Front desk 1', 'shift' => 'Morning', 'opening_amount' => 2000])->assertCreated();
    $this->postJson('/api/tills', ['name' => 'Front desk 2', 'shift' => 'Morning', 'opening_amount' => 2000])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'You already have Front desk 1 open. Close it before opening another till.');
});

test('closing a till is a blind count and a difference must be explained', function () {
    $cashier = actingAsStaff(StaffRole::FrontOffice);
    $till = openTill($cashier, '1000.00');
    $folio = Reservation::factory()->inHouse()->forRoom(cleanRoom())->create()->folioFor(FolioWindow::Guest);
    $this->postJson("/api/folios/{$folio->id}/payments", ['method' => 'Cash', 'amount' => 250])->assertCreated();
    $this->postJson('/api/petty-expenses', ['category' => 'Supplies', 'description' => 'Printer paper', 'payee' => 'Office shop', 'method' => 'Cash', 'amount' => 40])->assertCreated();

    $this->getJson('/api/tills')->assertOk()->assertJsonMissingPath('data.0.expected_amount');

    $this->postJson("/api/tills/{$till->id}/close", ['counted_amount' => 1200])
        ->assertUnprocessable()
        ->assertJsonPath('context.variance', '-10.00');

    $this->postJson("/api/tills/{$till->id}/close", ['counted_amount' => 1200, 'variance_note' => 'Change error, room 101'])
        ->assertOk()
        ->assertJsonPath('data.expected_amount', '1210.00')
        ->assertJsonPath('data.variance', '-10.00');
});

test('only the cashier who opened a till can close it', function () {
    $owner = staff(StaffRole::FrontOffice);
    $till = openTill($owner);
    actingAsStaff(StaffRole::FrontOffice);

    $this->postJson("/api/tills/{$till->id}/close", ['counted_amount' => 1000])->assertUnprocessable();
});
