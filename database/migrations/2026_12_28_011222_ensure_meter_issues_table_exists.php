<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('meter_issues')) {
            return;
        }

        Schema::create('meter_issues', function (Blueprint $table) {
            $table->id();

            $table->string('meter_number', 50);

            $table->foreign('meter_number')
                ->references('meter_number')
                ->on('concessionaires')
                ->restrictOnDelete();

            $table->string('issue_type', 50);

            $table->text('description');

            $table->date('reported_at');

            $table->string('status', 30)->default('REPORTED');

            $table->text('resolution')->nullable();

            $table->timestampTz('resolved_at')->nullable();

            $table->foreignId('reported_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->foreignId('resolved_by')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestampsTz();

            $table->index('meter_number');
            $table->index('status');
            $table->index('reported_at');
            $table->index('issue_type');
        });
    }

    public function down(): void
    {
        // Forward-only repair. Preserve existing meter issue records.
        // The canonical creation migration owns the table.
    }
};
