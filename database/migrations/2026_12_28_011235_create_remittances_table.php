<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('remittances', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('collector_id')->constrained('users')->restrictOnDelete();
            $table->date('collection_date');
            foreach (['cash', 'ewallet', 'bank_transfer'] as $channel) {
                $table->decimal('expected_'.$channel, 14, 2)->default(0);
                $table->decimal('declared_'.$channel, 14, 2)->default(0);
                $table->decimal('verified_'.$channel, 14, 2)->nullable();
            }
            $table->jsonb('verification_details')->nullable();
            $table->string('status', 20)->default('DRAFT');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('submitted_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('verified_at')->nullable();
            $table->text('remarks')->nullable();
            $table->foreignId('original_remittance_id')->nullable()->constrained('remittances')->restrictOnDelete();
            $table->foreignId('correction_request_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->timestampsTz();
            $table->index(['collector_id', 'collection_date', 'status']);
            $table->index(['status', 'submitted_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE remittances ADD CONSTRAINT remittances_status_check CHECK (status IN ('DRAFT','SUBMITTED','UNDER_REVIEW','DISCREPANCY','RECONCILED','VOIDED'))");
            DB::statement("ALTER TABLE remittances ADD CONSTRAINT remittances_amounts_check CHECK (expected_cash >= 0 AND declared_cash >= 0 AND (verified_cash IS NULL OR verified_cash >= 0) AND expected_ewallet >= 0 AND declared_ewallet >= 0 AND (verified_ewallet IS NULL OR verified_ewallet >= 0) AND expected_bank_transfer >= 0 AND declared_bank_transfer >= 0 AND (verified_bank_transfer IS NULL OR verified_bank_transfer >= 0))");
            DB::statement("ALTER TABLE remittances ADD CONSTRAINT remittances_submission_check CHECK ((submitted_by IS NULL) = (submitted_at IS NULL) AND (status = 'DRAFT' AND submitted_at IS NULL OR status <> 'DRAFT' AND submitted_at IS NOT NULL AND submitted_by = collector_id))");
            DB::statement("ALTER TABLE remittances ADD CONSTRAINT remittances_verification_check CHECK ((verified_by IS NULL) = (verified_at IS NULL) AND (verified_by IS NULL OR verified_by <> collector_id AND verified_at >= submitted_at) AND (status NOT IN ('DISCREPANCY','RECONCILED') OR verified_by IS NOT NULL AND verified_cash IS NOT NULL AND verified_ewallet IS NOT NULL AND verified_bank_transfer IS NOT NULL))");
            DB::statement("ALTER TABLE remittances ADD CONSTRAINT remittances_void_check CHECK ((status = 'VOIDED' AND voided_by IS NOT NULL AND voided_at IS NOT NULL AND correction_request_id IS NOT NULL AND voided_at >= submitted_at AND void_reason IS NOT NULL AND length(trim(void_reason)) > 0) OR (status <> 'VOIDED' AND voided_by IS NULL AND voided_at IS NULL AND void_reason IS NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('remittances');
    }
};
