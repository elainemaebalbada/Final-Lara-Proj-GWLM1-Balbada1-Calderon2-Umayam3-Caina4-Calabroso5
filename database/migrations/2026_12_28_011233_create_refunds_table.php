<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->foreignId('correction_request_id')->constrained()->restrictOnDelete();
            $table->foreignId('billing_adjustment_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->string('method', 20)->nullable();
            $table->string('external_reference', 150)->nullable();
            $table->text('reason');
            $table->string('status', 30)->default('PENDING_APPROVAL');
            $table->foreignId('authorized_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('authorized_at')->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('processed_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('verified_at')->nullable();
            $table->timestampsTz();
            $table->index(['payment_id', 'status']);
            $table->index('correction_request_id');
            $table->index('billing_adjustment_id');
            $table->index(['status', 'processed_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE refunds ADD CONSTRAINT refunds_amount_status_check CHECK (amount > 0 AND length(trim(reason)) > 0 AND status IN ('PENDING_APPROVAL', 'APPROVED', 'COMPLETED', 'REJECTED', 'CANCELLED'))");
            DB::statement("ALTER TABLE refunds ADD CONSTRAINT refunds_method_check CHECK (method IS NULL OR method IN ('CASH', 'EWALLET', 'BANK_TRANSFER'))");
            DB::statement("ALTER TABLE refunds ADD CONSTRAINT refunds_authorization_check CHECK ((authorized_by IS NULL) = (authorized_at IS NULL) AND (status NOT IN ('APPROVED', 'COMPLETED') OR authorized_by IS NOT NULL))");
            DB::statement("ALTER TABLE refunds ADD CONSTRAINT refunds_processing_check CHECK ((status = 'COMPLETED' AND processed_by IS NOT NULL AND processed_at IS NOT NULL AND method IS NOT NULL AND processed_at >= authorized_at AND (method = 'CASH' OR (external_reference IS NOT NULL AND length(trim(external_reference)) > 0))) OR (status <> 'COMPLETED' AND processed_by IS NULL AND processed_at IS NULL))");
            DB::statement("ALTER TABLE refunds ADD CONSTRAINT refunds_verification_check CHECK ((verified_by IS NULL AND verified_at IS NULL) OR (status = 'COMPLETED' AND verified_by IS NOT NULL AND verified_at IS NOT NULL AND verified_at >= processed_at))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
    }
};
