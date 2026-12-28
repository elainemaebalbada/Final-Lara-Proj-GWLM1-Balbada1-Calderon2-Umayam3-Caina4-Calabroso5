<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->foreignId('bill_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->integer('allocation_order');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['payment_id', 'bill_id'], 'payment_allocations_bill_unique');
            $table->unique(['payment_id', 'allocation_order'], 'payment_allocations_order_unique');
            $table->index('bill_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE payment_allocations ADD CONSTRAINT payment_allocations_amount_check CHECK (amount > 0 AND allocation_order > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_allocations');
    }
};
