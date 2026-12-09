<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The hotel bills in pesos, so room and service charges carry Philippine VAT (12%), not 21%.
 * Only the old 21% default is changed; a rate an admin set on purpose is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_settings', function (Blueprint $table) {
            $table->decimal('vat_rate', 5, 4)->default(0.12)->change();
        });

        DB::table('property_settings')->where('vat_rate', 0.21)->update(['vat_rate' => 0.12]);
    }

    public function down(): void
    {
        Schema::table('property_settings', function (Blueprint $table) {
            $table->decimal('vat_rate', 5, 4)->default(0.21)->change();
        });
    }
};
