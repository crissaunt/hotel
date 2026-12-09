<?php

use App\Enums\StaffRole;
use App\Models\Reservation;
use App\Models\Role;
use App\Models\RoomType;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(fn () => property());

test('signing in returns the permissions of the user\'s roles', function () {
    $user = staff(StaffRole::Housekeeping);
    $user->update(['password' => bcrypt('secret-pass')]);

    $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'secret-pass', 'device_name' => 'test'])
        ->assertOk()
        ->assertJsonPath('user.permissions', ['view-rooms', 'update-room-status', 'use-housekeeping', 'report-maintenance', 'manage-maintenance', 'manage-lost-and-found', 'use-traces']);
});

test('an admin holds only the admin portal permissions', function () {
    Sanctum::actingAs(staff(StaffRole::Admin));

    $this->getJson('/api/auth/me')->assertJsonPath('user.permissions', [
        'view-rooms', 'view-reservations', 'view-guests', 'view-folios',
        'manage-reservations', 'manage-guests', 'restrict-guests', 'take-deposits', 'manage-settings',
    ]);
});

test('an admin can book, assign a room and take a deposit from the admin portal', function () {
    actingAsStaff(StaffRole::Admin);
    $type = RoomType::factory()->create();
    $room = cleanRoom('101', $type);

    $booking = $this->postJson('/api/reservations', [
        'guest' => ['first_name' => 'Ama', 'last_name' => 'Serwaa', 'phone' => '0917 000 0000', 'nationality' => 'Filipino'],
        'room_type_id' => $type->id,
        'check_in' => '2026-11-24',
        'check_out' => '2026-11-26',
        'nightly_rate' => 242,
    ])->assertCreated()->json('data');

    $this->postJson("/api/reservations/{$booking['id']}/assign-room", ['room_id' => $room->id])->assertOk();
    $this->getJson('/api/admin/overview')->assertOk();
    $this->getJson('/api/reservations')->assertOk();
    $this->getJson('/api/rooms')->assertOk();
    $this->getJson('/api/companies')->assertOk();
    $this->postJson("/api/reservations/{$booking['id']}/payments", ['window' => 'A', 'method' => 'Card', 'amount' => 100])->assertSuccessful();
});

test('an admin cannot do front desk, cashiering, night audit, room status, reports or messages work', function () {
    actingAsStaff(StaffRole::Admin);
    $room = cleanRoom();
    $stay = Reservation::factory()->forRoom($room)->create();

    $this->postJson("/api/reservations/{$stay->id}/check-in", [])->assertForbidden();
    $this->getJson('/api/night-audit/checklist')->assertForbidden();
    $this->getJson('/api/reports/flash')->assertForbidden();
    $this->patchJson("/api/rooms/{$room->id}", ['housekeeping_status' => 'Dirty'])->assertForbidden();
    $this->postJson("/api/reservations/{$stay->id}/charges", ['description' => 'Minibar', 'amount' => 50])->assertForbidden();
    $this->getJson('/api/traces')->assertForbidden();
    $this->getJson('/api/tills')->assertForbidden();
    $this->getJson('/api/petty-expenses')->assertForbidden();
});

test('a switched-off role grants nothing', function () {
    $user = actingAsStaff(StaffRole::FrontOffice);
    Role::query()->where('code', StaffRole::FrontOffice->value)->update(['is_active' => false]);

    $this->getJson('/api/auth/me')->assertJsonPath('user.permissions', []);
    $this->getJson('/api/reservations')->assertForbidden();
});

test('housekeeping can update room status but cannot see guests, bookings or bills', function () {
    actingAsStaff(StaffRole::Housekeeping);
    $room = cleanRoom();

    $this->getJson('/api/rooms')->assertOk();
    $this->patchJson("/api/rooms/{$room->id}", ['housekeeping_status' => 'Dirty'])->assertOk();
    $this->getJson('/api/reservations')->assertForbidden();
    $this->getJson('/api/guests')->assertForbidden();
    $this->getJson('/api/tills')->assertForbidden();
    $this->getJson('/api/admin/overview')->assertForbidden();
});

test('restaurant staff can charge a meal to a room but never see the guest bill', function () {
    actingAsStaff(StaffRole::Restaurant);
    $stay = Reservation::factory()->inHouse()->billedToCompany()->forRoom(cleanRoom())->create();

    $this->getJson('/api/reservations?include_folios=1')
        ->assertOk()
        ->assertJsonMissingPath('data.0.folios');
    $this->getJson("/api/reservations/{$stay->id}")->assertJsonMissingPath('data.folios');
    $this->getJson("/api/reservations/{$stay->id}/folios")->assertForbidden();

    $this->postJson("/api/reservations/{$stay->id}/charges", ['description' => 'Restaurant - Dinner', 'amount' => 300])->assertCreated();
    $this->postJson("/api/reservations/{$stay->id}/payments", ['method' => 'Card', 'amount' => 300])->assertForbidden();
    $this->postJson("/api/reservations/{$stay->id}/check-out")->assertForbidden();
    $this->getJson('/api/guests')->assertForbidden();
});

test('front office staff work the whole front office portal but cannot open the admin portal', function () {
    actingAsStaff(StaffRole::FrontOffice);

    $this->getJson('/api/reservations')->assertOk();
    $this->getJson('/api/tills')->assertOk();
    $this->getJson('/api/city-ledger')->assertOk();
    $this->getJson('/api/night-audit/checklist')->assertOk();
    $this->getJson('/api/night-audit/runs')->assertOk();
    $this->getJson('/api/reports/flash')->assertOk();
    $this->getJson('/api/admin/catalogs/rooms')->assertForbidden();
});

test('events staff use only the events portal and messages', function () {
    $user = staff(StaffRole::Events);
    $user->update(['password' => bcrypt('secret-pass')]);

    $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'secret-pass', 'device_name' => 'test'])
        ->assertOk()
        ->assertJsonPath('user.permissions', ['use-events', 'use-traces']);

    Sanctum::actingAs($user);
    $this->getJson('/api/traces')->assertOk();
    $this->getJson('/api/rooms')->assertForbidden();
    $this->getJson('/api/reservations')->assertForbidden();
    $this->getJson('/api/guests')->assertForbidden();
    $this->getJson('/api/admin/overview')->assertForbidden();
});

test('front office reports are closed to other departments', function () {
    actingAsStaff(StaffRole::Housekeeping);
    $this->getJson('/api/reports/flash')->assertForbidden();

    actingAsStaff(StaffRole::Restaurant);
    $this->getJson('/api/reports/flash')->assertForbidden();
});

test('a user without any role can sign in but reach nothing', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('user.permissions', []);
    $this->getJson('/api/rooms')->assertForbidden();
});

test('sign-in tokens expire after a shift', function () {
    expect(config('sanctum.expiration'))->toBe(720);
});
