<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refund_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('refund_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_allocation_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['refund_id', 'payment_allocation_id'], 'refund_allocations_payment_unique');
            $table->index('payment_allocation_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE refund_allocations ADD CONSTRAINT refund_allocations_amount_check CHECK (amount > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('refund_allocations');
    }
};
