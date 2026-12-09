<?php

use App\Enums\StaffRole;
use App\Models\PropertySetting;
use App\Models\Role;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\TillSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/** Creates the property row the front-office rules read (business date, VAT, policies). */
function property(array $overrides = []): PropertySetting
{
    return PropertySetting::query()->create([
        'name' => 'Test Hotel',
        'currency' => 'PHP',
        'vat_rate' => 0.21,
        'business_date' => '2026-11-23',
        'cancellation_deadline_hours' => 24,
        'city_ledger_payment_days' => 30,
        ...$overrides,
    ]);
}

/** A staff member with one role. */
function staff(StaffRole $role): User
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::query()->firstOrCreate(['code' => $role->value], [
        'name' => $role->name, 'access_level' => 'Staff', 'permission_scope' => 'Test',
    ]));

    return $user;
}

/** Signs in as a staff member with one role for API calls. */
function actingAsStaff(StaffRole $role): User
{
    $user = staff($role);
    Sanctum::actingAs($user);

    return $user;
}

/** A vacant clean room of a room type. */
function cleanRoom(string $number = '101', ?RoomType $type = null): Room
{
    return Room::factory()->create(['number' => $number, 'room_type_id' => ($type ?? RoomType::factory()->create())->id]);
}

/** Opens a till for a user so they can handle cash. */
function openTill(User $user, string $float = '1000.00'): TillSession
{
    return TillSession::query()->create([
        'name' => 'Front desk '.$user->id,
        'business_date' => '2026-11-23',
        'opened_by' => $user->id,
        'opening_amount' => $float,
        'status' => 'Open',
        'opened_at' => now(),
    ]);
}
