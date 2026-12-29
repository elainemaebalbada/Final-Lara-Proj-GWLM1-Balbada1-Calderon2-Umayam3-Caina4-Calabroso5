<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meter_replacements', function (Blueprint $table) {
            // Existing histories remain unchanged: never manufacture missing readings.
            $table->foreignId('service_connection_id')->nullable()->constrained('service_connections')->restrictOnDelete();
            $table->foreignId('final_reading_id')->nullable()->constrained('meter_readings')->restrictOnDelete();
            $table->foreignId('baseline_reading_id')->nullable()->constrained('meter_readings')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('meter_replacements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('baseline_reading_id');
            $table->dropConstrainedForeignId('final_reading_id');
            $table->dropConstrainedForeignId('service_connection_id');
        });
    }
};
