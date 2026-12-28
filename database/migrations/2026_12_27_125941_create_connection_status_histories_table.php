<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('connection_status_histories', function (Blueprint $table) {
            $table->id();

            $table->foreignId('service_connection_id')
                ->constrained('service_connections')
                ->restrictOnDelete();

            $table->string('meter_number', 50)->nullable();

            $table->string('previous_status', 20);
            $table->string('new_status', 20);

            $table->timestampTz('effective_at');

            $table->text('reason');

            $table->foreignId('authorized_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestampsTz();

            $table->index([
                'service_connection_id',
                'effective_at'
            ]);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("
                ALTER TABLE connection_status_histories
                ADD CONSTRAINT connection_status_histories_previous_status_check
                CHECK (
                    previous_status IN (
                        'ACTIVE',
                        'DISCONNECTED',
                        'INACTIVE'
                    )
                )
            ");

            DB::statement("
                ALTER TABLE connection_status_histories
                ADD CONSTRAINT connection_status_histories_new_status_check
                CHECK (
                    new_status IN (
                        'ACTIVE',
                        'DISCONNECTED',
                        'INACTIVE'
                    )
                )
            ");

            DB::statement("
                ALTER TABLE connection_status_histories
                ADD CONSTRAINT connection_status_histories_transition_check
                CHECK (previous_status <> new_status)
            ");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('connection_status_histories');
    }
};
