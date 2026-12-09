<?php

namespace Database\Seeders;

use App\Enums\StaffRole;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Creates one admin account. Nothing is hard-coded: set these before running.
 *
 *   ADMIN_NAME, ADMIN_EMAIL, ADMIN_PASSWORD
 *
 * Run: php artisan db:seed --class=AdminAccountSeeder
 */
class AdminAccountSeeder extends Seeder
{
    public function run(): void
    {
        $name = trim((string) env('ADMIN_NAME', ''));
        $email = trim((string) env('ADMIN_EMAIL', ''));
        $password = (string) env('ADMIN_PASSWORD', '');

        if ($name === '' || $email === '' || strlen($password) < 8) {
            throw new RuntimeException('Set ADMIN_NAME, ADMIN_EMAIL and ADMIN_PASSWORD (at least 8 characters) before seeding.');
        }

        // Create the Administrator role if it does not exist yet, so this seeder works on its own.
        $adminRoleId = Role::query()->updateOrCreate(
            ['code' => StaffRole::Admin->value],
            ['name' => 'Administrator', 'access_level' => 'Admin portal', 'permission_scope' => 'Admin portal only', 'is_active' => true],
        )->id;

        $user = User::query()->updateOrCreate(
            ['email' => $email],
            ['name' => $name, 'password' => Hash::make($password)],
        );
        $user->roles()->syncWithoutDetaching([$adminRoleId]);
    }
}
