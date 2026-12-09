<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Guest profiles: VIP classification, the identity document on file, restricted (do-not-rent) records, and a link
 * from a merged duplicate to the profile it was merged into. Accounts can now be travel agencies with a commission.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guests', function (Blueprint $table) {
            $table->string('vip_level', 20)->nullable()->after('notes');
            $table->string('vip_note', 255)->nullable()->after('vip_level');
            $table->string('id_type', 30)->nullable()->after('passport_issued_at');
            $table->string('id_number', 60)->nullable()->after('id_type');
            $table->date('id_expires_on')->nullable()->after('id_number');
            $table->string('restriction', 30)->nullable()->index()->after('vip_note');
            $table->string('restriction_reason', 500)->nullable()->after('restriction');
            $table->foreignId('restricted_by')->nullable()->after('restriction_reason')->constrained('users')->nullOnDelete();
            $table->timestamp('restricted_at')->nullable()->after('restricted_by');
            $table->foreignId('merged_into_id')->nullable()->after('restricted_at')->constrained('guests')->nullOnDelete();
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->string('account_type', 20)->default('Company')->index()->after('name');
            $table->string('iata_number', 20)->nullable()->after('registration_number');
            $table->decimal('commission_rate', 5, 2)->nullable()->after('iata_number');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropIndex(['account_type']);
            $table->dropColumn(['account_type', 'iata_number', 'commission_rate']);
        });

        Schema::table('guests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('merged_into_id');
            $table->dropConstrainedForeignId('restricted_by');
            $table->dropIndex(['restriction']);
            $table->dropColumn(['vip_level', 'vip_note', 'id_type', 'id_number', 'id_expires_on', 'restriction', 'restriction_reason', 'restricted_at']);
        });
    }
};
