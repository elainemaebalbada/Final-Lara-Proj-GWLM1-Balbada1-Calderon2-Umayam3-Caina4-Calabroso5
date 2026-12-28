<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bills', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('service_connection_id')->constrained()->restrictOnDelete();
            $table->string('meter_number', 50);
            $table->foreign('meter_number')->references('meter_number')->on('concessionaires')->restrictOnDelete();
            $table->foreignId('classification_id')->constrained('concessionaire_classifications')->restrictOnDelete();
            $table->foreignId('water_rate_id')->constrained()->restrictOnDelete();
            $table->integer('ownership_version');
            $table->date('billing_period');
            $table->string('bill_type', 30);
            $table->jsonb('owner_snapshot');
            $table->jsonb('address_snapshot');
            $table->jsonb('classification_snapshot');
            $table->jsonb('tariff_snapshot');
            $table->jsonb('reading_breakdown');
            $table->jsonb('presentation_snapshot');
            $table->decimal('consumption', 14, 3);
            $table->decimal('unrounded_amount', 26, 7);
            $table->decimal('rounding_adjustment', 26, 7);
            $table->decimal('total_amount', 14, 2);
            $table->string('issue_status', 20)->default('DRAFT');
            $table->timestampTz('issued_at')->nullable();
            $table->date('due_date')->nullable();
            $table->foreignId('generated_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('issued_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('replaces_bill_id')->nullable()->constrained('bills')->restrictOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestampsTz();

            $table->index(['service_connection_id', 'ownership_version', 'billing_period'], 'bills_connection_owner_period_index');
            $table->index(['issue_status', 'due_date']);
            $table->index('meter_number');
            $table->index('water_rate_id');
            $table->index('replaces_bill_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE bills ADD CONSTRAINT bills_number_format_check CHECK (number ~ '^AQ-BIL-[0-9]{4}(0[1-9]|1[0-2])-[0-9]{5}$' AND right(number, 5) <> '00000')");
            DB::statement("ALTER TABLE bills ADD CONSTRAINT bills_type_check CHECK (bill_type IN ('REGULAR', 'CATCH_UP', 'FINAL', 'OWNERSHIP_SEGMENT'))");
            DB::statement("ALTER TABLE bills ADD CONSTRAINT bills_issue_status_check CHECK (issue_status IN ('DRAFT', 'ISSUED', 'CANCELLED'))");
            DB::statement('ALTER TABLE bills ADD CONSTRAINT bills_period_check CHECK (EXTRACT(DAY FROM billing_period) = 1 AND ownership_version > 0)');
            DB::statement('ALTER TABLE bills ADD CONSTRAINT bills_amount_check CHECK (consumption >= 0 AND unrounded_amount >= 0 AND total_amount >= 0 AND total_amount = ROUND(unrounded_amount, 2) AND rounding_adjustment = total_amount - unrounded_amount)');
            DB::statement("ALTER TABLE bills ADD CONSTRAINT bills_issuance_check CHECK (issue_status <> 'ISSUED' OR (issued_at IS NOT NULL AND issued_by IS NOT NULL AND due_date IS NOT NULL AND due_date >= (issued_at AT TIME ZONE 'Asia/Manila')::date))");
            DB::statement("ALTER TABLE bills ADD CONSTRAINT bills_cancellation_check CHECK (issue_status <> 'CANCELLED' OR (cancelled_at IS NOT NULL AND cancelled_by IS NOT NULL AND cancellation_reason IS NOT NULL AND length(trim(cancellation_reason)) > 0))");
            DB::statement('ALTER TABLE bills ADD CONSTRAINT bills_replacement_check CHECK (replaces_bill_id IS NULL OR replaces_bill_id <> id)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bills');
    }
};
