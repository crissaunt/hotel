<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reservation procedure brief: guest title and middle name, transport, room-type upgrades, and group bookings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guests', function (Blueprint $table) {
            $table->string('title', 10)->nullable()->after('last_name');
            $table->string('middle_name', 100)->nullable()->after('title');
        });

        Schema::table('reservations', function (Blueprint $table) {
            $table->string('transport_mode', 20)->nullable()->after('flight_origin');
            $table->string('transport_details', 150)->nullable()->after('transport_mode');
            $table->foreignId('upgraded_from_room_type_id')->nullable()->after('room_type_id')->constrained('room_types')->nullOnDelete();
            $table->boolean('upgrade_charged')->nullable()->after('upgraded_from_room_type_id');
            $table->string('group_reference', 50)->nullable()->index()->after('booking_source');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropIndex(['group_reference']);
            $table->dropColumn(['group_reference', 'upgrade_charged', 'transport_mode', 'transport_details']);
            $table->dropConstrainedForeignId('upgraded_from_room_type_id');
        });

        Schema::table('guests', function (Blueprint $table) {
            $table->dropColumn(['title', 'middle_name']);
        });
    }
};
