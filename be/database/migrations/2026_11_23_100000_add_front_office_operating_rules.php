<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Columns and tables the front-office rules need on top of the original schema:
 * one property configuration row (tax, currency, business date), billing windows on folios,
 * payments tied to tills and folios, company invoices as the city ledger, and a reviewable night audit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_settings', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->char('currency', 3)->default('PHP');
            $table->decimal('vat_rate', 5, 4)->default(0.21);
            $table->date('business_date');
            $table->unsignedSmallInteger('cancellation_deadline_hours')->default(24);
            $table->unsignedSmallInteger('city_ledger_payment_days')->default(30);
            $table->time('check_in_time')->default('14:00');
            $table->time('check_out_time')->default('12:00');
            $table->timestamps();
        });

        Schema::table('rooms', function (Blueprint $table) {
            // What housekeeping last saw in the room, kept apart from the desk's view so night audit can compare them.
            $table->string('housekeeping_occupancy')->default('Vacant')->after('housekeeping_status');
        });

        Schema::table('reservations', function (Blueprint $table) {
            // Which billing window each charge category goes to, e.g. {"Room":"B","Food & beverage":"A"}.
            $table->json('routing')->nullable()->after('guarantee_reference');
            $table->boolean('balance_on_account_approved')->default(false)->after('routing');
            $table->timestamp('cancelled_at')->nullable()->after('balance_on_account_approved');
            $table->string('cancellation_reason')->nullable()->after('cancelled_at');
        });

        Schema::table('folios', function (Blueprint $table) {
            // Window A is the guest's bill, window B the company's or third party's.
            $table->char('window', 1)->default('A')->after('reservation_id');
            $table->foreignId('company_id')->nullable()->after('billing_guest_id')->constrained()->nullOnDelete();
            $table->unique(['reservation_id', 'window']);
        });

        Schema::table('till_sessions', function (Blueprint $table) {
            $table->string('shift')->nullable()->after('name');
            $table->decimal('expected_amount', 12, 2)->nullable()->after('closing_amount');
            $table->decimal('variance', 12, 2)->nullable()->after('expected_amount');
            $table->string('variance_note')->nullable()->after('variance');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->decimal('amount_paid', 12, 2)->default(0)->after('total_amount');
            $table->timestamp('statement_sent_at')->nullable()->after('amount_paid');
            $table->index(['company_id', 'status']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('folio_id')->nullable()->after('reservation_id')->constrained()->nullOnDelete();
            $table->foreignId('till_session_id')->nullable()->after('folio_id')->constrained()->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->after('till_session_id')->constrained()->nullOnDelete();
            $table->index(['till_session_id', 'status']);
        });

        Schema::table('night_audit_runs', function (Blueprint $table) {
            $table->decimal('policy_fees', 12, 2)->default(0)->after('other_charges');
            $table->json('checklist')->nullable()->after('payments');
        });
    }

    public function down(): void
    {
        Schema::table('night_audit_runs', function (Blueprint $table) {
            $table->dropColumn(['policy_fees', 'checklist']);
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['till_session_id', 'status']);
            $table->dropConstrainedForeignId('invoice_id');
            $table->dropConstrainedForeignId('till_session_id');
            $table->dropConstrainedForeignId('folio_id');
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'status']);
            $table->dropColumn(['amount_paid', 'statement_sent_at']);
        });
        Schema::table('till_sessions', function (Blueprint $table) {
            $table->dropColumn(['shift', 'expected_amount', 'variance', 'variance_note']);
        });
        Schema::table('folios', function (Blueprint $table) {
            $table->dropUnique(['reservation_id', 'window']);
            $table->dropConstrainedForeignId('company_id');
            $table->dropColumn('window');
        });
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn(['routing', 'balance_on_account_approved', 'cancelled_at', 'cancellation_reason']);
        });
        Schema::table('rooms', function (Blueprint $table) {
            $table->dropColumn('housekeeping_occupancy');
        });
        Schema::dropIfExists('property_settings');
    }
};
