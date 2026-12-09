<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The individual reservation card (Fig. 2.1): guest address, guest type, who booked and how to reach them,
 * the flight, who guarantees the stay, the discount, who took and approved the booking, and every amendment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guests', function (Blueprint $table) {
            $table->text('address')->nullable()->after('nationality');
        });

        Schema::table('reservations', function (Blueprint $table) {
            $table->string('guest_type', 30)->nullable()->after('purpose');
            $table->string('booker_name')->nullable()->after('guest_type');
            $table->string('booker_phone', 50)->nullable()->after('booker_name');
            $table->string('flight_number', 20)->nullable()->after('arrival_time');
            $table->string('flight_origin', 100)->nullable()->after('flight_number');
            $table->string('guaranteed_by', 20)->nullable()->after('guarantee_reference');
            $table->string('guarantee_account_number', 50)->nullable()->after('guaranteed_by');
            $table->string('discount_reason')->nullable()->after('discount_value');
            $table->foreignId('entered_by')->nullable()->after('special_requests')->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->after('entered_by')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
        });

        Schema::create('reservation_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('detail', 500);
            $table->foreignId('noted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('noted_at');
            $table->index(['reservation_id', 'noted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_changes');

        Schema::table('reservations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('entered_by');
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['guest_type', 'booker_name', 'booker_phone', 'flight_number', 'flight_origin', 'guaranteed_by', 'guarantee_account_number', 'discount_reason', 'approved_at']);
        });

        Schema::table('guests', function (Blueprint $table) {
            $table->dropColumn('address');
        });
    }
};
