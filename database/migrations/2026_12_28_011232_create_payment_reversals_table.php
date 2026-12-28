<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_reversals', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('payment_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('correction_request_id')->unique()->constrained()->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->text('reason');
            $table->foreignId('authorized_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('executed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('executed_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->index('executed_at');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE payment_reversals ADD CONSTRAINT payment_reversals_amount_check CHECK (amount > 0 AND length(trim(reason)) > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_reversals');
    }
};
