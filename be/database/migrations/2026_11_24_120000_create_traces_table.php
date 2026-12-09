<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Messages (traces) to other departments, such as "baby cot in 104 before 14:00". */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('traces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('department');
            $table->text('message');
            $table->date('due_date')->nullable();
            $table->string('status')->default('Open');
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('resolved_by')->nullable()->constrained('users');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['department', 'status', 'due_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('traces');
    }
};
