<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_adjustments', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('bill_id')->constrained()->restrictOnDelete();
            $table->foreignId('correction_request_id')->constrained()->restrictOnDelete();
            $table->string('type', 10);
            $table->decimal('amount', 14, 2);
            $table->text('reason');
            $table->jsonb('computation_snapshot');
            $table->foreignId('authorized_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('executed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('executed_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['bill_id', 'executed_at']);
            $table->index('correction_request_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE billing_adjustments ADD CONSTRAINT billing_adjustments_amount_type_check CHECK (amount > 0 AND type IN ('DEBIT', 'CREDIT') AND length(trim(reason)) > 0)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_adjustments');
    }
};
