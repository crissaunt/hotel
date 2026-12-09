<?php

use App\Enums\StaffRole;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\RoomRate;
use App\Models\RoomType;
use App\Models\TillSession;

beforeEach(fn () => property());

test('a deposit taken before arrival opens the guest window and stamps the till', function () {
    $desk = actingAsStaff(StaffRole::FrontOffice);
    $reservation = Reservation::factory()->forRoom(cleanRoom())->create(['status' => 'Confirmed']);

    $payment = $this->postJson("/api/reservations/{$reservation->id}/payments", ['method' => 'Cash', 'amount' => 500, 'reference' => 'Advance deposit'])
        ->assertCreated()
        ->assertJsonPath('data.amount', '500.00');

    $tillId = $payment->json('data.till_session_id');
    expect($reservation->folios()->count())->toBe(1)
        ->and($reservation->folios()->first()->payments()->first()->till_session_id)->toBe($tillId)
        ->and(TillSession::query()->findOrFail($tillId)->opened_by)->toBe($desk->id);
});

test('a stay with no company window cannot take a window B payment', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $reservation = Reservation::factory()->inHouse()->forRoom(cleanRoom())->create();

    $this->postJson("/api/reservations/{$reservation->id}/payments", ['window' => 'B', 'method' => 'Card', 'amount' => 100])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'This stay has no company window.');
});

test('a discount replaces the previous one and can be removed', function () {
    $desk = actingAsStaff(StaffRole::FrontOffice);
    openTill($desk);
    $reservation = Reservation::factory()->inHouse()->forRoom(cleanRoom())->create();
    $this->postJson("/api/reservations/{$reservation->id}/payments", ['method' => 'Cash', 'amount' => 1000])->assertCreated();
    $this->postJson("/api/reservations/{$reservation->id}/charges", ['description' => 'Restaurant - Dinner', 'amount' => 400])->assertCreated();

    $this->postJson("/api/reservations/{$reservation->id}/discount", ['amount' => 50, 'reason' => 'Service recovery'])->assertCreated();
    $this->postJson("/api/reservations/{$reservation->id}/discount", ['amount' => 80, 'reason' => 'Manager approval'])->assertCreated();

    $active = fn () => $reservation->folios()->with('entries')->get()->flatMap->entries
        ->where('entry_type', 'discount')->where('status', 'Posted');
    expect($active())->toHaveCount(1)
        ->and($active()->first()->amount)->toBe('-80.00');

    $this->deleteJson("/api/reservations/{$reservation->id}/discount")->assertNoContent();
    expect($active())->toHaveCount(0);
});

test('wake-up calls are scheduled during the stay and marked done', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $reservation = Reservation::factory()->inHouse()->forRoom(cleanRoom())->create();

    $call = $this->postJson("/api/reservations/{$reservation->id}/wake-up-calls", ['date' => '2026-11-23', 'time' => '06:30', 'note' => 'Airport'])
        ->assertCreated()->json('data');

    $this->patchJson("/api/wake-up-calls/{$call['id']}", ['status' => 'Completed'])->assertOk();
    $this->getJson("/api/reservations/{$reservation->id}")
        ->assertJsonPath('data.wake_up_calls.0.time', '06:30')
        ->assertJsonPath('data.wake_up_calls.0.status', 'Completed');
});

test('the public site books at the best available rate without signing in', function () {
    $type = RoomType::factory()->create(['name' => 'Deluxe', 'max_occupancy' => 3]);
    cleanRoom('201', $type);
    $plan = RatePlan::query()->create(['name' => 'Best available', 'code' => RatePlan::BEST_AVAILABLE, 'is_active' => true]);
    RoomRate::query()->create(['room_type_id' => $type->id, 'rate_plan_id' => $plan->id, 'amount' => '423.50', 'currency' => 'PHP', 'valid_from' => '2026-01-01', 'valid_to' => '2027-12-31', 'is_active' => true]);

    $this->getJson('/api/public/availability?check_in=2026-12-01&check_out=2026-12-03')
        ->assertOk()
        ->assertJsonPath('data.0.available', 1)
        ->assertJsonPath('data.0.nightly_rate', '423.50');

    $booking = [
        'room_type_id' => $type->id, 'check_in' => '2026-12-20', 'check_out' => '2026-12-22', 'adults' => 2,
        'guest' => ['first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => 'ana@example.com', 'phone' => '0917 000 0000'],
    ];
    $this->postJson('/api/public/reservations', $booking)
        ->assertCreated()
        ->assertJsonPath('data.nightly_rate', '423.50');

    $this->postJson('/api/public/reservations', $booking)->assertUnprocessable();
});
