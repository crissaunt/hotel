<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Extra room status codes used by most hotels:
 * VI / OI come from inspected_at (cleaned and passed inspection),
 * DND / MUR are guest requests kept in service_request.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->timestamp('inspected_at')->nullable()->after('housekeeping_occupancy');
            $table->string('service_request')->nullable()->after('inspected_at');
        });
    }

    public function down(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->dropColumn(['inspected_at', 'service_request']);
        });
    }
};
