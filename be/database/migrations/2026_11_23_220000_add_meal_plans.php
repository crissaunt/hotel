<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Meal plans (RO, BB, HB, FB, AI) ride on rate plans: the rate says which meals the room price includes.
 * The booking keeps its own copy, so changing a rate plan later never changes what a guest was sold.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rate_plans', function (Blueprint $table) {
            $table->string('meal_plan', 2)->default('RO')->after('code');
            $table->json('included_meals')->nullable()->after('meal_plan');
            $table->string('description')->nullable()->after('included_meals');
            $table->unsignedSmallInteger('sort_order')->default(0)->after('description');
        });

        Schema::table('reservations', function (Blueprint $table) {
            $table->string('meal_plan', 2)->default('RO')->after('rate_plan_name');
            $table->json('included_meals')->nullable()->after('meal_plan');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn(['meal_plan', 'included_meals']);
        });
        Schema::table('rate_plans', function (Blueprint $table) {
            $table->dropColumn(['meal_plan', 'included_meals', 'description', 'sort_order']);
        });
    }
};
