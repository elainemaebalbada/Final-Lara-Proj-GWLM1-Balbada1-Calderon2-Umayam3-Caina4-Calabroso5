<?php

use App\Enums\CorrectionStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('correction_requests', function (Blueprint $table) {
            $table->id();

            $table->string('number', 40)->unique();

            $table->foreignId('requested_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('entity_type', 80);
            $table->string('entity_key', 100);
            $table->string('correction_type', 80);

            $table->text('reason');

            $table->jsonb('requested_changes');
            $table->jsonb('original_values');

            $table->string('status', 30)
                ->default(CorrectionStatus::PENDING->value);

            $table->foreignId('reviewed_by')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->text('review_notes')->nullable();

            $table->timestampTz('reviewed_at')->nullable();

            $table->foreignId('executed_by')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestampTz('executed_at')->nullable();

            $table->timestampsTz();

            $table->index('status');
            $table->index('requested_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('correction_requests');
    }
};
