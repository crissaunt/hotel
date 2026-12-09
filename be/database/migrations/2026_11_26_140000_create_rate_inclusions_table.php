<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rate_inclusions', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('code', 20)->unique();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('room_rate_rate_inclusion', function (Blueprint $table) {
            $table->foreignId('room_rate_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rate_inclusion_id')->constrained()->cascadeOnDelete();
            $table->primary(['room_rate_id', 'rate_inclusion_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_rate_rate_inclusion');
        Schema::dropIfExists('rate_inclusions');
    }
};
