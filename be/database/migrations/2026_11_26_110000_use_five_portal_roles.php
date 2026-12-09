<?php

use App\Enums\StaffRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * One role per portal: Administrator, Front Office Operations, Restaurant and Bar, Events and Convention, Housekeeping.
 * Staff who held the old front office roles (manager, front desk, cashier, night auditor) move to Front Office Operations,
 * then those roles are removed.
 */
return new class extends Migration
{
    private const OLD_FRONT_OFFICE_ROLES = ['manager', 'front_desk', 'cashier', 'night_auditor'];

    private const DESCRIPTIONS = [
        'admin' => ['Admin portal', 'Rooms, rates, policies, roles and staff accounts'],
        'front_office' => ['Staff', 'Reservations, front desk, cashiering, night audit and reports'],
        'restaurant' => ['Staff', 'Restaurant and bar orders, and room charges'],
        'events' => ['Staff', 'Events, guest rates and event reports'],
        'housekeeping' => ['Staff', 'Room status and housekeeping work'],
    ];

    public function up(): void
    {
        $now = now();
        foreach (StaffRole::cases() as $role) {
            [$level, $scope] = self::DESCRIPTIONS[$role->value];
            $exists = DB::table('user_roles')->where('code', $role->value)->exists();
            DB::table('user_roles')->updateOrInsert(
                ['code' => $role->value],
                // Existing roles keep their description and on/off switch; every role takes its portal's name.
                ['name' => $role->label(), 'updated_at' => $now, ...($exists ? [] : [
                    'access_level' => $level, 'permission_scope' => $scope, 'is_active' => true, 'created_at' => $now,
                ])],
            );
        }

        $frontOffice = DB::table('user_roles')->where('code', StaffRole::FrontOffice->value)->value('id');
        $oldRoles = DB::table('user_roles')->whereIn('code', self::OLD_FRONT_OFFICE_ROLES)->pluck('id');
        if ($oldRoles->isEmpty()) {
            return;
        }

        $holders = DB::table('role_user')->whereIn('role_id', $oldRoles)->distinct()->pluck('user_id');
        DB::table('role_user')->insertOrIgnore($holders->map(fn ($userId) => [
            'role_id' => $frontOffice, 'user_id' => $userId, 'created_at' => $now, 'updated_at' => $now,
        ])->all());

        DB::table('role_user')->whereIn('role_id', $oldRoles)->delete();
        DB::table('user_roles')->whereIn('id', $oldRoles)->delete();
    }

    public function down(): void
    {
        // The old roles are not recreated: which of them each person held is not kept.
    }
};
