<?php

use App\Enums\ReservationStatus;
use App\Enums\StaffRole;
use App\Models\Guest;
use App\Models\GuestPreference;
use App\Models\Reservation;

beforeEach(fn () => property());

test('the desk finds a returning guest by full name with their stays and preferences', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $florence = Guest::factory()->create(['first_name' => 'Florence Cris', 'last_name' => 'Solayao', 'phone' => '0992 545 0721', 'email' => 'florence@example.test']);
    Guest::factory()->create(['first_name' => 'Florence', 'last_name' => 'Cris Solayao', 'phone' => '0917 000 0000', 'email' => null]);
    Guest::factory()->create(['first_name' => 'Someone', 'last_name' => 'Else']);
    Reservation::factory()->for($florence, 'leadGuest')->create(['status' => ReservationStatus::CheckedOut, 'check_in' => '2026-10-01', 'check_out' => '2026-10-03']);
    GuestPreference::query()->create(['guest_id' => $florence->id, 'category' => 'Room', 'preference' => 'High floor', 'scope' => 'All stays', 'status' => 'Active']);

    $response = $this->getJson('/api/guests/lookup?name='.urlencode('  florence  cris solayao ').'&contact='.urlencode('+63 992 545 0721'))
        ->assertOk()
        ->assertJsonCount(2, 'data');

    // The guest whose phone matches comes first, whichever way the name was split.
    $response->assertJsonPath('data.0.id', $florence->id)
        ->assertJsonPath('data.0.contact_match', true)
        ->assertJsonPath('data.0.visits', 1)
        ->assertJsonPath('data.0.preferences.0.preference', 'High floor')
        ->assertJsonPath('data.0.stays.0.status', 'Checked out')
        ->assertJsonPath('data.1.contact_match', false)
        ->assertJsonPath('data.1.visits', 0);
});

test('a guest profile can be loaded by id', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $guest = Guest::factory()->create(['first_name' => 'Kenji', 'last_name' => 'Sato']);

    $this->getJson("/api/guests/lookup?guest_id={$guest->id}")->assertOk()->assertJsonPath('data.0.full_name', 'Kenji Sato');
});

test('only staff who can see guests can look them up', function () {
    actingAsStaff(StaffRole::Housekeeping);

    $this->getJson('/api/guests/lookup?name=Kenji+Sato')->assertForbidden();
});
