<?php

use App\Enums\StaffRole;
use App\Models\Reservation;
use App\Models\Trace;

beforeEach(fn () => property());

test('front desk sends a booking trace to housekeeping', function () {
    $clerk = actingAsStaff(StaffRole::FrontOffice);
    $reservation = Reservation::factory()->forRoom(cleanRoom('104'))->create();

    $this->postJson('/api/traces', ['department' => 'housekeeping', 'message' => 'Baby cot before 14:00', 'due_date' => '2026-11-24', 'reservation_id' => $reservation->id])
        ->assertCreated()
        ->assertJsonPath('data.department', 'housekeeping')
        ->assertJsonPath('data.status', 'Open')
        ->assertJsonPath('data.room', '104')
        ->assertJsonPath('data.created_by', $clerk->name);
});

test('housekeeping inbox excludes restaurant traces', function () {
    $clerk = staff(StaffRole::FrontOffice);
    Trace::query()->create(['department' => 'housekeeping', 'message' => 'Extra towels', 'created_by' => $clerk->id]);
    Trace::query()->create(['department' => 'restaurant', 'message' => 'Birthday cake', 'created_by' => $clerk->id]);
    actingAsStaff(StaffRole::Housekeeping);

    $this->getJson('/api/traces')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.message', 'Extra towels');
});

test('housekeeping marks its trace done', function () {
    $trace = Trace::query()->create(['department' => 'housekeeping', 'message' => 'Extra towels', 'created_by' => staff(StaffRole::FrontOffice)->id]);
    $attendant = actingAsStaff(StaffRole::Housekeeping);

    $this->patchJson("/api/traces/{$trace->id}", ['status' => 'Done'])
        ->assertOk()->assertJsonPath('data.status', 'Done')->assertJsonPath('data.resolved_by', $attendant->name);
});

test('restaurant cannot resolve a housekeeping trace', function () {
    $trace = Trace::query()->create(['department' => 'housekeeping', 'message' => 'Extra towels', 'created_by' => staff(StaffRole::FrontOffice)->id]);
    actingAsStaff(StaffRole::Restaurant);

    $this->patchJson("/api/traces/{$trace->id}", ['status' => 'Done'])->assertForbidden();
});

test('a trace needs a message and a real department', function () {
    actingAsStaff(StaffRole::FrontOffice);

    $this->postJson('/api/traces', ['department' => 'spa', 'message' => ''])
        ->assertUnprocessable()->assertJsonValidationErrors(['department', 'message']);
});

test('traces can be listed for one booking', function () {
    $clerk = actingAsStaff(StaffRole::FrontOffice);
    $reservation = Reservation::factory()->forRoom(cleanRoom())->create();
    Trace::query()->create(['department' => 'cashier', 'message' => 'Split bill', 'reservation_id' => $reservation->id, 'created_by' => $clerk->id]);
    Trace::query()->create(['department' => 'cashier', 'message' => 'Other guest', 'created_by' => $clerk->id]);

    $this->getJson("/api/traces?reservation_id={$reservation->id}")->assertOk()->assertJsonCount(1, 'data');
});
