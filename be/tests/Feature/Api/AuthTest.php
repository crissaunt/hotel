<?php

use App\Enums\StaffRole;

beforeEach(fn () => property());

test('staff log in with email and password and receive a token', function () {
    $user = staff(StaffRole::FrontOffice);

    $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password', 'device_name' => 'desk-1'])
        ->assertOk()
        ->assertJsonStructure(['token', 'user' => ['id', 'name', 'roles']])
        ->assertJsonPath('user.roles.0', 'front_office');
});

test('a wrong password is rejected', function () {
    $user = staff(StaffRole::FrontOffice);

    $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'nope', 'device_name' => 'desk-1'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

test('the api requires a signed-in user', function () {
    $this->getJson('/api/reservations')->assertUnauthorized();
});

test('roles limit what staff can do', function () {
    actingAsStaff(StaffRole::Restaurant);

    $this->getJson('/api/night-audit/checklist')->assertForbidden();
    $this->getJson('/api/admin/catalogs/rooms')->assertForbidden();
    // Reports & analysis is part of Front Office Operations.
    $this->getJson('/api/reports/flash')->assertForbidden();
});

test('a request without a valid token gets a 401 even when it does not ask for JSON', function () {
    property();
    $this->get('/api/rooms', ['Authorization' => 'Bearer not-a-token', 'Accept' => 'text/html'])->assertUnauthorized();
});
