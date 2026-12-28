<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bill_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bill_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_connection_id')->constrained()->restrictOnDelete();
            $table->date('billing_period');
            $table->string('coverage_type', 20);
            $table->timestampTz('coverage_start');
            $table->timestampTz('coverage_end');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['bill_id', 'billing_period', 'coverage_start', 'coverage_end'], 'bill_periods_bill_interval_unique');
            $table->index(['service_connection_id', 'billing_period']);
            $table->index(['service_connection_id', 'coverage_start', 'coverage_end'], 'bill_periods_connection_interval_index');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE bill_periods ADD CONSTRAINT bill_periods_type_check CHECK (coverage_type IN ('FULL_PERIOD', 'PARTIAL_SEGMENT'))");
            DB::statement('ALTER TABLE bill_periods ADD CONSTRAINT bill_periods_interval_check CHECK (EXTRACT(DAY FROM billing_period) = 1 AND coverage_end > coverage_start)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bill_periods');
    }
};
