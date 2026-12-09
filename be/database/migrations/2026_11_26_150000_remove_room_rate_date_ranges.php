<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Room rates apply on every night: no start or end date.
 * The rates were entered as valid from 1 Dec 2026, so nothing could be sold before then
 * and the New reservation form showed no meal plans. A blank date means "always valid".
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('room_rates')->update(['valid_from' => null, 'valid_to' => null]);
    }

    public function down(): void
    {
        // The old date ranges are not kept; rolling back leaves the rates always valid.
    }
};
