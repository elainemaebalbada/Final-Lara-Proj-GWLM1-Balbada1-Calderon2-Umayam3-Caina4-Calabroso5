<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Refuse to silently adopt a pre-existing replacement table.
        if (Schema::hasTable('meter_replacements')) {
            throw new \RuntimeException(
                'The meter_replacements table already exists. Reconcile the migration history before continuing.'
            );
        }

        Schema::create('meter_replacements', function (Blueprint $table) {
            $table->id();

            $table->string('old_meter_number', 50);

            $table->string('new_meter_number', 50);

            $table->foreign('old_meter_number')
                ->references('meter_number')
                ->on('concessionaires')
                ->restrictOnDelete();

            $table->foreign('new_meter_number')
                ->references('meter_number')
                ->on('concessionaires')
                ->restrictOnDelete();

            $table->date('replacement_date');

            $table->decimal('old_final_reading', 14, 3);

            $table->decimal('new_initial_reading', 14, 3);

            $table->text('reason');

            $table->foreignId('recorded_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestampsTz();

            $table->unique('old_meter_number');
            $table->unique('new_meter_number');

            $table->index('replacement_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meter_replacements');
    }
};
