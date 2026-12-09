<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Guest details the wizard collects but did not store: landline, and passport details for foreign guests. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guests', function (Blueprint $table) {
            $table->string('landline', 50)->nullable()->after('phone');
            $table->boolean('is_foreign')->default(false)->after('nationality');
            $table->string('country_of_origin', 100)->nullable()->after('is_foreign');
            $table->string('passport_number', 50)->nullable()->after('country_of_origin');
            $table->date('passport_issued_at')->nullable()->after('passport_number');
            $table->string('next_destination', 100)->nullable()->after('passport_issued_at');
        });
    }

    public function down(): void
    {
        Schema::table('guests', function (Blueprint $table) {
            $table->dropColumn(['landline', 'is_foreign', 'country_of_origin', 'passport_number', 'passport_issued_at', 'next_destination']);
        });
    }
};
