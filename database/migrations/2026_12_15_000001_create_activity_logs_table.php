<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('actor_role', 20)->nullable();
            $table->string('actor_designation', 30)->nullable();

            $table->string('action', 80);
            $table->string('entity_type', 80);
            $table->string('entity_key', 100)->nullable();

            $table->text('description');

            $table->jsonb('old_values')->nullable();
            $table->jsonb('new_values')->nullable();

            $table->text('reason')->nullable();
            $table->string('ip_address', 45)->nullable();

            $table->timestampTz('created_at')->useCurrent();

            $table->index('user_id');
            $table->index(['entity_type', 'entity_key']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
