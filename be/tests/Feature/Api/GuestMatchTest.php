<?php

use App\Enums\StaffRole;
use App\Models\Guest;
use App\Models\RoomType;

beforeEach(fn () => property());

function guestBooking(RoomType $type, array $guest): array
{
    return [
        'guest' => $guest + ['phone' => '0917 000 0000', 'nationality' => 'Filipino'],
        'room_type_id' => $type->id,
        'check_in' => '2026-11-24',
        'check_out' => '2026-11-26',
        'nightly_rate' => 242,
    ];
}

test('a returning guest with the same name and email is reused', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    cleanRoom('101', $type);
    $existing = Guest::factory()->create(['first_name' => 'Ama', 'last_name' => 'Serwaa', 'email' => 'ama@example.com', 'phone' => null]);

    $this->postJson('/api/reservations', guestBooking($type, ['first_name' => 'ama', 'last_name' => 'SERWAA', 'email' => 'AMA@example.com']))
        ->assertCreated()
        ->assertJsonPath('data.guest.id', $existing->id);

    expect(Guest::query()->count())->toBe(1);
});

test('a returning guest is matched by phone when the email is new', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    cleanRoom('101', $type);
    $existing = Guest::factory()->create(['first_name' => 'Kofi', 'last_name' => 'Mensah', 'email' => 'old@example.com', 'phone' => '+233 20 000 0000']);

    $this->postJson('/api/reservations', guestBooking($type, ['first_name' => 'Kofi', 'last_name' => 'Mensah', 'phone' => '+233 20 000 0000', 'email' => 'new@example.com']))
        ->assertCreated()
        ->assertJsonPath('data.guest.id', $existing->id);

    expect(Guest::query()->count())->toBe(1)
        ->and($existing->refresh()->email)->toBe('old@example.com');
});

test('a shared name alone does not reuse another guest', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    cleanRoom('101', $type);
    Guest::factory()->create(['first_name' => 'John', 'last_name' => 'Smith', 'email' => 'john1@example.com', 'phone' => '111']);

    $this->postJson('/api/reservations', guestBooking($type, ['first_name' => 'John', 'last_name' => 'Smith', 'email' => 'john2@example.com', 'phone' => '222']))
        ->assertCreated();

    expect(Guest::query()->count())->toBe(2);
});

test('a shared email alone does not reuse a guest with a different name', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    cleanRoom('101', $type);
    Guest::factory()->create(['first_name' => 'Ama', 'last_name' => 'Serwaa', 'email' => 'family@example.com']);

    $this->postJson('/api/reservations', guestBooking($type, ['first_name' => 'Yaw', 'last_name' => 'Serwaa', 'email' => 'family@example.com']))
        ->assertCreated();

    expect(Guest::query()->count())->toBe(2);
});

test('a matched guest gets blank details filled but keeps existing ones', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $type = RoomType::factory()->create();
    cleanRoom('101', $type);
    $existing = Guest::factory()->create(['first_name' => 'Efua', 'last_name' => 'Asante', 'email' => 'efua@example.com', 'phone' => '555', 'nationality' => null]);

    $this->postJson('/api/reservations', guestBooking($type, ['first_name' => 'Efua', 'last_name' => 'Asante', 'email' => 'efua@example.com', 'nationality' => 'Ghanaian', 'phone' => '999']))
        ->assertCreated();

    $existing->refresh();
    expect($existing->nationality)->toBe('Ghanaian')
        ->and($existing->phone)->toBe('555');
});

test('the client form reuses a guest already in the database', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $existing = Guest::factory()->create(['first_name' => 'Abena', 'last_name' => 'Boateng', 'email' => 'abena@example.com']);

    $this->postJson('/api/guests', ['first_name' => 'Abena', 'last_name' => 'Boateng', 'email' => 'abena@example.com'])
        ->assertSuccessful()
        ->assertJsonPath('data.id', $existing->id);

    expect(Guest::query()->count())->toBe(1);
});
