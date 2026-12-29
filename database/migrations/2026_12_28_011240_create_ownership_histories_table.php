<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ownership_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_connection_id')->constrained()->restrictOnDelete();
            $table->string('meter_number', 50);
            $table->foreign('meter_number')->references('meter_number')->on('concessionaires')->restrictOnDelete();
            $table->jsonb('previous_owner');
            $table->jsonb('new_owner');
            $table->unsignedInteger('previous_ownership_version');
            $table->unsignedInteger('new_ownership_version');
            $table->foreignId('final_reading_id')->unique()->constrained('meter_readings')->restrictOnDelete();
            $table->date('effective_date')->nullable();
            $table->string('status', 20)->default('PENDING');
            $table->text('reason');
            $table->foreignId('authorized_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('completed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['service_connection_id', 'previous_ownership_version'], 'ownership_connection_version_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ownership_histories');
    }
};
