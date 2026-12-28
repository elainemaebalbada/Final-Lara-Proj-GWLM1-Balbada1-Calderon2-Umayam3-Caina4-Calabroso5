<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('service_connection_id')->constrained()->restrictOnDelete();
            $table->string('meter_number', 50);
            $table->foreign('meter_number')->references('meter_number')->on('concessionaires')->restrictOnDelete();
            $table->integer('ownership_version');
            $table->jsonb('payer_snapshot');
            $table->decimal('amount', 14, 2);
            $table->string('method', 20);
            $table->string('payment_provider', 100)->nullable();
            $table->string('external_reference', 150)->nullable();
            $table->decimal('cash_tender', 14, 2)->nullable();
            $table->decimal('cash_change', 14, 2)->nullable();
            $table->string('status', 20)->default('RECORDED');
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('received_at');
            $table->text('remarks')->nullable();
            $table->timestampsTz();
            $table->unique(['method', 'payment_provider', 'external_reference'], 'payments_noncash_reference_unique');
            $table->index(['service_connection_id', 'ownership_version', 'received_at'], 'payments_connection_owner_date_index');
            $table->index(['received_by', 'received_at']);
            $table->index(['status', 'received_at']);
            $table->index('meter_number');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_number_check CHECK (number ~ '^AQ-PAY-[0-9]{4}(0[1-9]|1[0-2])-[0-9]{5}$' AND right(number, 5) <> '00000')");
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_status_check CHECK (status IN ('RECORDED', 'REVERSED'))");
            DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amount_check CHECK (amount > 0 AND ownership_version > 0)');
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_method_details_check CHECK ((method = 'CASH' AND payment_provider IS NULL AND external_reference IS NULL AND cash_tender IS NOT NULL AND cash_change IS NOT NULL AND cash_tender >= amount AND cash_change = cash_tender - amount) OR (method IN ('EWALLET', 'BANK_TRANSFER') AND payment_provider IS NOT NULL AND length(trim(payment_provider)) > 0 AND external_reference IS NOT NULL AND length(trim(external_reference)) > 0 AND cash_tender IS NULL AND cash_change IS NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
