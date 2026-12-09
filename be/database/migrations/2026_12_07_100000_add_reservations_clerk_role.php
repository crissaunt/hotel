<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Temporary: kept only so `migrate:rollback` can undo the Reservations Clerk role.
 * Delete this file after rolling it back.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Intentionally empty: the Reservations Clerk role was removed.
    }

    public function down(): void
    {
        $roleId = DB::table('user_roles')->where('code', 'reservations_clerk')->value('id');
        if ($roleId !== null) {
            DB::table('role_user')->where('role_id', $roleId)->delete();
            DB::table('user_roles')->where('id', $roleId)->delete();
        }

        DB::table('user_roles')->where('code', 'front_office')
            ->update(['permission_scope' => 'Reservations, front desk, cashiering, night audit and reports', 'updated_at' => now()]);
    }
};
