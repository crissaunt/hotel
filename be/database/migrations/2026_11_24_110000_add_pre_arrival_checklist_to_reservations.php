<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The Desk's pre-arrival checklist, done the evening before arrival. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->boolean('pre_arrival_room_blocked')->default(false)->after('special_requests');
            $table->boolean('pre_arrival_registration_prepared')->default(false)->after('pre_arrival_room_blocked');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn(['pre_arrival_room_blocked', 'pre_arrival_registration_prepared']);
        });
    }
};
