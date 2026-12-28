<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bill_meter_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bill_id')->constrained()->restrictOnDelete();
            $table->foreignId('meter_reading_id')->constrained()->restrictOnDelete();
            $table->decimal('included_consumption', 14, 3);
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['bill_id', 'meter_reading_id']);
            $table->index('meter_reading_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE bill_meter_readings ADD CONSTRAINT bill_meter_readings_consumption_check CHECK (included_consumption >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bill_meter_readings');
    }
};
