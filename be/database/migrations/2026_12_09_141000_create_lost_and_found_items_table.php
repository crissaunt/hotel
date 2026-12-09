<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lost_and_found_items', function (Blueprint $table) {
            $table->id();
            $table->string('item_number')->unique()->nullable();
            $table->foreignId('room_id')->nullable()->constrained()->nullOnDelete();
            $table->string('location');
            $table->string('storage_location');
            $table->string('category');
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->string('description');
            $table->date('found_on');
            $table->foreignId('found_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('found_by_name');
            $table->string('status')->default('Stored');
            $table->string('claimed_by')->nullable();
            $table->string('claim_note')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('logged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lost_and_found_items');
    }
};
