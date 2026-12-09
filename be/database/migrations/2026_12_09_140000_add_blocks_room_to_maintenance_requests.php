<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maintenance_requests', function (Blueprint $table) {
            // A request that takes the room out of service until it is fixed. Off for minor faults and for occupied rooms.
            $table->boolean('blocks_room')->default(true)->after('status');
            $table->foreignId('reported_by')->nullable()->after('assigned_to')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('maintenance_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reported_by');
            $table->dropColumn('blocks_room');
        });
    }
};
