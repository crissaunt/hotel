<?php

use App\Enums\FolioWindow;
use App\Enums\StaffRole;
use App\Models\Reservation;

beforeEach(fn () => property());

test('the flash report gives occupancy, ADR and RevPAR from posted room nights', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $rooms = collect(['101', '102', '103', '104'])->map(fn ($number) => cleanRoom($number));
    foreach ([['101', '200.00'], ['102', '300.00']] as [$number, $amount]) {
        $reservation = Reservation::factory()->inHouse()->forRoom($rooms->firstWhere('number', $number))->create();
        $reservation->folioFor(FolioWindow::Guest)->entries()->create([
            'entry_type' => 'room', 'status' => 'Posted', 'description' => 'Room night', 'category' => 'Room',
            'amount' => $amount, 'entry_date' => '2026-11-22', 'posted_at' => now(),
        ]);
    }

    $this->getJson('/api/reports/flash?date=2026-11-22')
        ->assertOk()
        ->assertJsonPath('data.day.rooms_available', 4)
        ->assertJsonPath('data.day.rooms_occupied', 2)
        ->assertJsonPath('data.day.occupancy_percent', 50)
        ->assertJsonPath('data.day.adr', '250.00')
        ->assertJsonPath('data.day.revpar', '125.00');
});
