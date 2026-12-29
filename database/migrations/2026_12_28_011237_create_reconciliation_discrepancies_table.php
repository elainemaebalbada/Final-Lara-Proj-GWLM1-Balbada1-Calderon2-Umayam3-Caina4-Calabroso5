<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reconciliation_discrepancies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('remittance_id')->constrained()->restrictOnDelete();
            $table->string('type', 40);
            $table->string('payment_method', 20)->nullable();
            $table->decimal('expected_amount', 14, 2)->nullable();
            $table->decimal('actual_amount', 14, 2)->nullable();
            $table->decimal('variance', 14, 2)->nullable();
            $table->text('description');
            $table->string('status', 20)->default('OPEN');
            $table->foreignId('identified_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('identified_at');
            $table->foreignId('resolved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('resolution_notes')->nullable();
            $table->timestampTz('resolved_at')->nullable();
            $table->foreignId('correction_request_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['remittance_id', 'status']);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE reconciliation_discrepancies ADD CONSTRAINT reconciliation_discrepancies_type_check CHECK (type IN ('SHORTAGE','OVERAGE','MISSING_REFERENCE','UNVERIFIED_NONCASH','INCORRECT_RECORD','DUPLICATE_RECORD','MISSING_REMITTANCE','OTHER') AND status IN ('OPEN','UNDER_REVIEW','RESOLVED') AND length(trim(description)) > 0)");
            DB::statement("ALTER TABLE reconciliation_discrepancies ADD CONSTRAINT reconciliation_discrepancies_method_check CHECK (payment_method IS NULL OR payment_method IN ('CASH','EWALLET','BANK_TRANSFER'))");
            DB::statement("ALTER TABLE reconciliation_discrepancies ADD CONSTRAINT reconciliation_discrepancies_variance_check CHECK ((type IN ('SHORTAGE','OVERAGE') AND payment_method IS NOT NULL AND expected_amount IS NOT NULL AND actual_amount IS NOT NULL AND expected_amount >= 0 AND actual_amount >= 0 AND variance IS NOT NULL AND variance = actual_amount - expected_amount AND (type = 'SHORTAGE' AND variance < 0 OR type = 'OVERAGE' AND variance > 0)) OR (type NOT IN ('SHORTAGE','OVERAGE') AND expected_amount IS NULL AND actual_amount IS NULL AND variance IS NULL))");
            DB::statement("ALTER TABLE reconciliation_discrepancies ADD CONSTRAINT reconciliation_discrepancies_resolution_check CHECK ((status = 'RESOLVED' AND resolved_by IS NOT NULL AND resolved_at IS NOT NULL AND resolved_at >= identified_at AND resolution_notes IS NOT NULL AND length(trim(resolution_notes)) > 0) OR (status <> 'RESOLVED' AND resolved_by IS NULL AND resolved_at IS NULL AND resolution_notes IS NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reconciliation_discrepancies');
    }
};
