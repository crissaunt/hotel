<?php

use App\Enums\ReservationStatus;
use App\Enums\StaffRole;
use App\Http\Resources\GuestResource;
use App\Models\Company;
use App\Models\Guest;
use App\Models\Reservation;
use App\Models\RoomType;

beforeEach(fn () => property());

test('the directory lists guests with their stays, VIP level and restriction', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $guest = Guest::factory()->create(['first_name' => 'Ana', 'last_name' => 'Reyes', 'vip_level' => 'VIP']);
    Reservation::factory()->forRoom(cleanRoom())->create(['lead_guest_id' => $guest->id, 'status' => ReservationStatus::CheckedOut, 'check_in' => '2026-10-01', 'check_out' => '2026-10-03']);
    Guest::factory()->create(['restriction' => 'Credit hold', 'restriction_reason' => 'Unpaid bill']);

    $this->getJson('/api/guests?per_page=100&vip=1')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.vip_level', 'VIP')
        ->assertJsonPath('data.0.visits', 1)
        ->assertJsonPath('data.0.last_stay', '2026-10-03');
    $this->getJson('/api/guests?restricted=1')->assertJsonCount(1, 'data')->assertJsonPath('data.0.restriction.kind', 'Credit hold');
});

test('a profile is edited with its ID document and VIP classification', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $guest = Guest::factory()->create();

    $this->patchJson("/api/guests/{$guest->id}", ['id_type' => 'Passport', 'id_number' => 'P1234567', 'id_expires_on' => '2030-01-01', 'vip_level' => 'VVIP', 'vip_note' => 'Board member', 'notes' => 'Prefers a quiet room'])
        ->assertOk()
        ->assertJsonPath('data.id_number', 'P1234567')
        ->assertJsonPath('data.vip_level', 'VVIP')
        ->assertJsonPath('data.notes', 'Prefers a quiet room');
});

test('an unknown VIP level is refused', function () {
    actingAsStaff(StaffRole::FrontOffice);

    $this->patchJson('/api/guests/'.Guest::factory()->create()->id, ['vip_level' => 'Platinum'])->assertUnprocessable();
});

test('staff who cannot edit profiles see only the last four characters of an ID number', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $guest = Guest::factory()->create(['id_type' => 'National ID', 'id_number' => 'ABCD-1234-5678']);
    expect(Gate::allows('manage-guests'))->toBeTrue();

    $resource = (new GuestResource($guest))->resolve();
    expect($resource['id_number'])->toBe('ABCD-1234-5678');

    Gate::define('manage-guests', fn () => false);
    expect((new GuestResource($guest))->resolve()['id_number'])->toBe('••••5678');
});

test('preferences are added and removed', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $guest = Guest::factory()->create();

    $id = $this->postJson("/api/guests/{$guest->id}/preferences", ['category' => 'Allergy', 'preference' => 'No peanuts'])
        ->assertCreated()->assertJsonPath('data.scope', 'All stays')->json('data.id');
    $this->getJson("/api/guests/{$guest->id}")->assertJsonPath('data.preferences.0.preference', 'No peanuts');

    $this->deleteJson("/api/guest-preferences/{$id}")->assertNoContent();
    expect($guest->preferences()->count())->toBe(0);
});

test('a restriction records who placed it and can be lifted', function () {
    $clerk = actingAsStaff(StaffRole::FrontOffice);
    $guest = Guest::factory()->create();

    $this->postJson("/api/guests/{$guest->id}/restriction", ['restriction' => 'Do not rent', 'reason' => 'Damaged room 204, case 2026-11'])
        ->assertOk()
        ->assertJsonPath('data.restriction.kind', 'Do not rent')
        ->assertJsonPath('data.restriction.by', $clerk->name);

    $this->deleteJson("/api/guests/{$guest->id}/restriction")->assertOk()->assertJsonPath('data.restriction', null);
});

test('a restriction needs a reason', function () {
    actingAsStaff(StaffRole::FrontOffice);

    $this->postJson('/api/guests/'.Guest::factory()->create()->id.'/restriction', ['restriction' => 'Do not rent'])->assertUnprocessable();
});

test('a do-not-rent guest cannot be booked, and the message does not repeat the reason', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    cleanRoom('101', $type);
    $guest = Guest::factory()->create(['restriction' => 'Do not rent', 'restriction_reason' => 'Secret reason']);

    $this->postJson('/api/reservations', ['guest_id' => $guest->id, 'room_type_id' => $type->id, 'check_in' => '2026-11-24', 'check_out' => '2026-11-25', 'nightly_rate' => 242])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'This guest’s profile is restricted (do not rent). A supervisor must review the profile before a booking can be made.');
});

test('duplicates are grouped by name, email or phone', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $first = Guest::factory()->create(['first_name' => 'Jose', 'last_name' => 'Cruz', 'email' => 'jose@example.com', 'phone' => '0917 555 0101']);
    $byName = Guest::factory()->create(['first_name' => 'jose ', 'last_name' => 'CRUZ', 'email' => null, 'phone' => null]);
    $byPhone = Guest::factory()->create(['first_name' => 'J.', 'last_name' => 'Cruz', 'email' => null, 'phone' => '+63 917 555 0101']);
    Guest::factory()->create(['first_name' => 'Someone', 'last_name' => 'Else', 'email' => 'else@example.com', 'phone' => '0918 000 0000']);

    $groups = $this->getJson('/api/guests/duplicates')->assertOk()->json('data');

    expect($groups)->toHaveCount(1)
        ->and(collect($groups[0]['guests'])->pluck('id')->sort()->values()->all())->toBe([$first->id, $byName->id, $byPhone->id])
        ->and($groups[0]['reasons'])->toBe(['Same name', 'Same phone']);
});

test('merging moves stays and preferences and archives the duplicate', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $keep = Guest::factory()->create(['email' => null, 'notes' => 'Likes tea']);
    $duplicate = Guest::factory()->create(['email' => 'dup@example.com', 'notes' => 'Late riser', 'vip_level' => 'VIP', 'restriction' => 'Credit hold', 'restriction_reason' => 'Unpaid']);
    $stay = Reservation::factory()->forRoom(cleanRoom())->create(['lead_guest_id' => $duplicate->id]);
    $duplicate->preferences()->create(['category' => 'Room', 'preference' => 'High floor']);

    $this->postJson("/api/guests/{$keep->id}/merge", ['duplicate_id' => $duplicate->id])
        ->assertOk()
        ->assertJsonPath('data.email', 'dup@example.com')
        ->assertJsonPath('data.vip_level', 'VIP')
        ->assertJsonPath('data.restriction.kind', 'Credit hold')
        ->assertJsonPath('data.notes', "Likes tea\nLate riser");

    expect($stay->fresh()->lead_guest_id)->toBe($keep->id)
        ->and($keep->preferences()->count())->toBe(1)
        ->and(Guest::query()->find($duplicate->id))->toBeNull()
        ->and(Guest::withTrashed()->find($duplicate->id)->merged_into_id)->toBe($keep->id);
});

test('a profile cannot be merged into itself', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $guest = Guest::factory()->create();

    $this->postJson("/api/guests/{$guest->id}/merge", ['duplicate_id' => $guest->id])->assertUnprocessable();
});

test('a travel agency account keeps its IATA number and commission', function () {
    actingAsStaff(StaffRole::FrontOffice);

    $id = $this->postJson('/api/companies', ['name' => 'Island Trips', 'account_type' => 'Travel agency', 'iata_number' => '12345678', 'commission_rate' => 10])
        ->assertCreated()
        ->assertJsonPath('data.account_type', 'Travel agency')
        ->json('data.id');

    $this->patchJson("/api/companies/{$id}", ['name' => 'Island Trips Inc.', 'commission_rate' => 12.5, 'is_active' => false])
        ->assertOk()
        ->assertJsonPath('data.commission_rate', '12.50');
    $this->getJson('/api/companies')->assertJsonCount(0, 'data');
    $this->getJson('/api/companies?include_inactive=1')->assertJsonPath('data.0.name', 'Island Trips Inc.');
});

test('editing a company keeps its own registration number', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $company = Company::factory()->create(['registration_number' => 'TIN-1']);

    $this->patchJson("/api/companies/{$company->id}", ['name' => $company->name, 'registration_number' => 'TIN-1'])->assertOk();
});

test('housekeeping cannot edit or restrict guests', function () {
    actingAsStaff(StaffRole::Housekeeping);
    $guest = Guest::factory()->create();

    $this->patchJson("/api/guests/{$guest->id}", ['notes' => 'x'])->assertForbidden();
    $this->postJson("/api/guests/{$guest->id}/restriction", ['restriction' => 'Do not rent', 'reason' => 'x'])->assertForbidden();
});
