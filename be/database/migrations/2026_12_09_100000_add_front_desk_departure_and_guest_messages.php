<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Front desk: an approved late check-out time on the stay, and messages taken at the desk for in-house guests.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->time('late_checkout_time')->nullable()->after('check_out');
        });

        Schema::create('guest_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $table->string('from_name', 150);
            $table->string('from_contact', 100)->nullable();
            $table->text('message');
            $table->foreignId('taken_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('taken_at');
            $table->foreignId('delivered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('delivered_at')->nullable();
            $table->index(['reservation_id', 'delivered_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_messages');

        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn('late_checkout_time');
        });
    }
};
