<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Room assignment rules: buildings, guest room preferences and out-of-order / out-of-service blocks. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->string('building', 50)->nullable()->after('floor');
        });

        Schema::table('reservations', function (Blueprint $table) {
            $table->boolean('is_vip')->default(false)->after('special_requests');
            $table->unsignedSmallInteger('preferred_floor')->nullable()->after('is_vip');
            $table->string('preferred_building', 50)->nullable()->after('preferred_floor');
        });

        Schema::create('room_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->string('kind');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('reason', 200);
            $table->timestamp('released_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['room_id', 'starts_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_blocks');

        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn(['is_vip', 'preferred_floor', 'preferred_building']);
        });

        Schema::table('rooms', function (Blueprint $table) {
            $table->dropColumn('building');
        });
    }
};
