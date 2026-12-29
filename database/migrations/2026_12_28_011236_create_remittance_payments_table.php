<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('remittance_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('remittance_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->decimal('included_amount', 14, 2);
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['remittance_id', 'payment_id']);
            $table->index('payment_id');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE remittance_payments ADD CONSTRAINT remittance_payments_positive_check CHECK (included_amount > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('remittance_payments');
    }
};
