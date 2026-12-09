<?php

use App\Enums\FolioWindow;
use App\Enums\Occupancy;
use App\Enums\StaffRole;
use App\Models\PropertySetting;
use App\Models\Reservation;

beforeEach(fn () => property());

test('the day cannot close while the checklist has blocking items', function () {
    $auditor = actingAsStaff(StaffRole::FrontOffice);
    Reservation::factory()->forRoom(cleanRoom('104'))->create(['check_in' => '2026-11-23']);
    openTill($auditor);

    $this->getJson('/api/night-audit/checklist')->assertOk()->assertJsonPath('can_close', false);
    $this->postJson('/api/night-audit/run')
        ->assertUnprocessable()
        ->assertJsonPath('context.blocking', ['Arrivals checked in, marked no-show, or cancelled', 'All tills counted and closed']);
});

test('the audit posts tonight at the night’s own rate, taxes it, and advances the business date', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $room = cleanRoom('101');
    $room->update(['housekeeping_occupancy' => Occupancy::Occupied]);
    $reservation = Reservation::factory()->inHouse()->forRoom($room)->create(['check_in' => '2026-11-22', 'check_out' => '2026-11-25', 'nightly_rate' => '242.00']);
    $reservation->reservationRooms()->first()->nightlyRates()->create(['stay_date' => '2026-11-23', 'amount' => '300.00']);

    $this->postJson('/api/night-audit/run')
        ->assertCreated()
        ->assertJsonPath('data.business_date', '2026-11-23')
        ->assertJsonPath('data.room_charges', '300.00')
        ->assertJsonPath('data.tax_amount', '63.00');

    expect(PropertySetting::current()->business_date->toDateString())->toBe('2026-11-24')
        ->and($reservation->folioFor(FolioWindow::Guest)->entries()->where('entry_type', 'room')->value('amount'))->toBe('300.00');

    $this->postJson('/api/night-audit/run')->assertCreated()->assertJsonPath('data.business_date', '2026-11-24');
});

test('a room the desk shows empty but housekeeping finds occupied blocks the audit', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $room = cleanRoom('201');
    $room->update(['housekeeping_occupancy' => Occupancy::Occupied]);

    $this->getJson('/api/night-audit/checklist')
        ->assertOk()
        ->assertJsonPath('steps.0.done', false)
        ->assertJsonPath('steps.0.items.0.type', 'Sleeper');
});

test('the audit cannot close a business date that is still ahead of the calendar date', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $this->travelTo('2026-11-22 23:00');

    $this->getJson('/api/night-audit/checklist')
        ->assertOk()
        ->assertJsonPath('today', '2026-11-22')
        ->assertJsonPath('ahead_of_today', true)
        ->assertJsonPath('can_close', false);
    $this->postJson('/api/night-audit/run')->assertUnprocessable();

    expect(PropertySetting::current()->business_date->toDateString())->toBe('2026-11-23');
});

test('the audit can close the business date once the calendar reaches it, even after midnight', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $this->travelTo('2026-11-24 01:30');

    $this->getJson('/api/night-audit/checklist')->assertOk()->assertJsonPath('ahead_of_today', false);
    $this->postJson('/api/night-audit/run')->assertCreated()->assertJsonPath('data.business_date', '2026-11-23');
});

test('night audit summary reconciles pending room charges, projected tax, cashier tills, and folio balances', function () {
    $auditor = actingAsStaff(StaffRole::FrontOffice);
    $room = cleanRoom('101');
    $room->update(['housekeeping_occupancy' => Occupancy::Occupied]);
    $stay = Reservation::factory()->inHouse()->forRoom($room)->create([
        'check_in' => '2026-11-22',
        'check_out' => '2026-11-25',
        'nightly_rate' => '300.00',
    ]);
    $till = openTill($auditor);

    $this->postJson("/api/reservations/{$stay->id}/charges", [
        'description' => 'Dinner',
        'category' => 'Food & beverage',
        'amount' => 100,
    ])->assertCreated();

    $this->postJson("/api/reservations/{$stay->id}/payments", [
        'window' => 'A',
        'method' => 'Cash',
        'amount' => 100,
    ])->assertSuccessful();

    $summary = $this->getJson('/api/night-audit/summary')->assertOk();
    $summary->assertJsonPath('data.business_date', '2026-11-23')
        ->assertJsonPath('data.revenue.pending_room_charges', '300.00')
        ->assertJsonPath('data.revenue.pending_room_count', 1)
        ->assertJsonPath('data.revenue.other_charges', '100.00')
        ->assertJsonPath('data.revenue.existing_tax', '21.00')
        ->assertJsonPath('data.revenue.projected_tax', '84.00')
        ->assertJsonPath('data.revenue.payments_received', '100.00')
        ->assertJsonPath('data.cashier.tills.0.status', 'Open')
        ->assertJsonPath('data.cashier.tills.0.expected_amount', null)
        ->assertJsonPath('data.cashier.payments_by_method.0.method', 'Cash')
        ->assertJsonPath('data.cashier.payments_by_method.0.total', '100.00');

    // Close till so expected cash and variance become visible, then run audit and confirm numbers match.
    $this->postJson("/api/tills/{$till->id}/close", ['counted_amount' => 1100])->assertOk();

    $this->getJson('/api/night-audit/summary')
        ->assertOk()
        ->assertJsonPath('data.cashier.tills.0.status', 'Closed')
        ->assertJsonPath('data.cashier.tills.0.expected_amount', '1100.00')
        ->assertJsonPath('data.cashier.tills.0.variance', '0.00');

    $this->postJson('/api/night-audit/run')
        ->assertCreated()
        ->assertJsonPath('data.room_charges', '300.00')
        ->assertJsonPath('data.other_charges', '100.00')
        ->assertJsonPath('data.tax_amount', '84.00')
        ->assertJsonPath('data.payments', '100.00');
});

test('batch no-show processing marks only due arrivals and posts guaranteed policy fees', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $dueGuaranteed = Reservation::factory()->guaranteedByCard()->forRoom(cleanRoom('104'))->create([
        'check_in' => '2026-11-23',
        'check_out' => '2026-11-25',
        'nightly_rate' => '250.00',
    ]);
    $futureArrival = Reservation::factory()->forRoom(cleanRoom('105'))->create([
        'check_in' => '2026-11-24',
        'check_out' => '2026-11-26',
    ]);

    $this->postJson('/api/night-audit/no-shows')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.reservation_id', $dueGuaranteed->id)
        ->assertJsonPath('data.0.policy_fee', '250.00');

    expect($dueGuaranteed->fresh()->status->value)->toBe('No show')
        ->and($futureArrival->fresh()->status->value)->toBe('Confirmed');

    $this->postJson('/api/night-audit/no-shows')->assertUnprocessable();
});

test('non front office roles cannot view night audit summary or process no-shows', function () {
    actingAsStaff(StaffRole::Admin);

    $this->getJson('/api/night-audit/summary')->assertForbidden();
    $this->postJson('/api/night-audit/no-shows')->assertForbidden();
});
