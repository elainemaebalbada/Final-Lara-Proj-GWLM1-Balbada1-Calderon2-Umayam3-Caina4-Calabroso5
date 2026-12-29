<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('connection_status_histories', function (Blueprint $table) {
            // Historical transitions remain nullable rather than inventing readings.
            $table->foreignId('final_reading_id')->nullable()->constrained('meter_readings')->restrictOnDelete();
            $table->foreignId('baseline_reading_id')->nullable()->constrained('meter_readings')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('connection_status_histories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('baseline_reading_id');
            $table->dropConstrainedForeignId('final_reading_id');
        });
    }
};
