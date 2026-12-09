<?php

use App\Enums\StaffRole;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

beforeEach(fn () => property());

/** The built-in role row with the name the admin portal shows. */
function namedRole(StaffRole $role, string $name): Role
{
    return Role::query()->updateOrCreate(['code' => $role->value], ['name' => $name, 'access_level' => 'Staff', 'permission_scope' => 'Test', 'is_active' => true]);
}

function account(array $overrides = []): array
{
    return [
        'name' => 'Maria Santos', 'email' => 'maria@hotel.test', 'role' => 'Front Office Operations',
        'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1', 'status' => 'Active',
        ...$overrides,
    ];
}

test('an admin creates a staff account that can sign in with its role', function () {
    namedRole(StaffRole::FrontOffice, 'Front Office Operations');
    actingAsStaff(StaffRole::Admin);

    $this->postJson('/api/admin/catalogs/staffAccounts', account())
        ->assertCreated()
        ->assertJsonPath('data.name', 'Maria Santos')
        ->assertJsonPath('data.email', 'maria@hotel.test')
        ->assertJsonPath('data.role', 'Front Office Operations')
        ->assertJsonPath('data.status', 'Active')
        ->assertJsonMissingPath('data.password');

    $this->postJson('/api/auth/login', ['email' => 'maria@hotel.test', 'password' => 'secret-pass-1', 'device_name' => 'test'])
        ->assertOk()
        ->assertJsonPath('user.roles', ['front_office']);
});

test('an admin creates another admin account', function () {
    namedRole(StaffRole::Admin, 'Administrator');
    actingAsStaff(StaffRole::Admin);

    $this->postJson('/api/admin/catalogs/staffAccounts', account(['name' => 'Second Admin', 'email' => 'admin2@hotel.test', 'role' => 'Administrator']))
        ->assertCreated()
        ->assertJsonPath('data.role', 'Administrator');
});

test('a new account needs a confirmed password of 8 characters, a unique email and an active role', function () {
    namedRole(StaffRole::FrontOffice, 'Front Office Operations');
    namedRole(StaffRole::Restaurant, 'Restaurant and Bar')->update(['is_active' => false]);
    actingAsStaff(StaffRole::Admin);
    User::factory()->create(['email' => 'taken@hotel.test']);

    $this->postJson('/api/admin/catalogs/staffAccounts', account(['password' => '', 'password_confirmation' => '']))->assertJsonValidationErrors('password');
    $this->postJson('/api/admin/catalogs/staffAccounts', account(['password' => 'short', 'password_confirmation' => 'short']))->assertJsonValidationErrors('password');
    $this->postJson('/api/admin/catalogs/staffAccounts', account(['password_confirmation' => 'different-1']))->assertJsonValidationErrors('password');
    $this->postJson('/api/admin/catalogs/staffAccounts', account(['email' => 'taken@hotel.test']))->assertJsonValidationErrors('email');
    $this->postJson('/api/admin/catalogs/staffAccounts', account(['role' => 'Restaurant and Bar']))->assertJsonValidationErrors('role');
    $this->postJson('/api/admin/catalogs/staffAccounts', account(['role' => 'Wizard']))->assertJsonValidationErrors('role');
});

test('editing an account keeps its password unless a new one is given, which signs it out everywhere', function () {
    namedRole(StaffRole::FrontOffice, 'Front Office Operations');
    namedRole(StaffRole::Restaurant, 'Restaurant and Bar');
    actingAsStaff(StaffRole::Admin);
    $id = $this->postJson('/api/admin/catalogs/staffAccounts', account())->json('data.id');
    $user = User::query()->findOrFail($id);
    $user->createToken('desk');

    $this->patchJson("/api/admin/catalogs/staffAccounts/{$id}", account(['role' => 'Restaurant and Bar', 'password' => '', 'password_confirmation' => '']))
        ->assertOk()->assertJsonPath('data.role', 'Restaurant and Bar');
    expect(Hash::check('secret-pass-1', $user->fresh()->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(1);

    $this->patchJson("/api/admin/catalogs/staffAccounts/{$id}", account(['role' => 'Restaurant and Bar', 'password' => 'new-pass-22', 'password_confirmation' => 'new-pass-22']))->assertOk();
    expect(Hash::check('new-pass-22', $user->fresh()->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(0);
});

test('an inactive account cannot sign in and is signed out', function () {
    namedRole(StaffRole::FrontOffice, 'Front Office Operations');
    actingAsStaff(StaffRole::Admin);
    $id = $this->postJson('/api/admin/catalogs/staffAccounts', account())->json('data.id');
    User::query()->findOrFail($id)->createToken('desk');

    $this->patchJson("/api/admin/catalogs/staffAccounts/{$id}", account(['status' => 'Inactive', 'password' => '', 'password_confirmation' => '']))
        ->assertOk()->assertJsonPath('data.status', 'Inactive');

    expect(User::query()->findOrFail($id)->tokens()->count())->toBe(0);
    $this->postJson('/api/auth/login', ['email' => 'maria@hotel.test', 'password' => 'secret-pass-1', 'device_name' => 'test'])
        ->assertJsonValidationErrors('email');
});

test('staff accounts are never deleted, so their work stays on record', function () {
    namedRole(StaffRole::FrontOffice, 'Front Office Operations');
    actingAsStaff(StaffRole::Admin);
    $id = $this->postJson('/api/admin/catalogs/staffAccounts', account())->json('data.id');

    $this->deleteJson("/api/admin/catalogs/staffAccounts/{$id}")->assertUnprocessable();
    expect(User::query()->find($id))->not->toBeNull();
});

test('the last active admin cannot be switched off or moved to another role', function () {
    namedRole(StaffRole::Admin, 'Administrator');
    namedRole(StaffRole::FrontOffice, 'Front Office Operations');
    $me = actingAsStaff(StaffRole::Admin);
    $mine = ['name' => $me->name, 'email' => $me->email, 'password' => '', 'password_confirmation' => ''];

    $this->patchJson("/api/admin/catalogs/staffAccounts/{$me->id}", [...$mine, 'role' => 'Administrator', 'status' => 'Inactive'])->assertJsonValidationErrors('status');
    $this->patchJson("/api/admin/catalogs/staffAccounts/{$me->id}", [...$mine, 'role' => 'Front Office Operations', 'status' => 'Active'])->assertJsonValidationErrors('role');
});

test('only admins can manage staff accounts', function () {
    actingAsStaff(StaffRole::FrontOffice);
    $this->getJson('/api/admin/catalogs/staffAccounts')->assertForbidden();

    actingAsStaff(StaffRole::Admin);
    $this->getJson('/api/admin/catalogs/staffAccounts')->assertOk()->assertJsonMissingPath('data.0.password');
});
