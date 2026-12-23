<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('concessionaires', function (Blueprint $table) {
            // Meter number is the primary key.
            // String storage preserves leading zeros.
            $table->string('meter_number', 50)->primary();

            $table->foreignId('service_connection_id')
                ->constrained('service_connections')
                ->restrictOnDelete();

            $table->foreignId('classification_id')
                ->constrained('concessionaire_classifications')
                ->restrictOnDelete();

            $table->string('first_name', 100);
            $table->string('middle_name', 100)->nullable();
            $table->string('last_name', 100);

            $table->string('establishment_name', 150)->nullable();
            $table->string('contact_number', 30)->nullable();

            $table->date('installation_date');

            $table->decimal('initial_reading', 14, 3);

            $table->string('status', 20)->default('ACTIVE');

            $table->foreignId('registered_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestampTz('registered_at')->useCurrent();

            $table->timestampsTz();

            $table->index('service_connection_id');
            $table->index('classification_id');
            $table->index('status');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("
                ALTER TABLE concessionaires
                ADD CONSTRAINT concessionaires_status_check
                CHECK (
                    status IN (
                        'ACTIVE',
                        'DISCONNECTED',
                        'INACTIVE',
                        'REPLACED'
                    )
                )
            ");

            DB::statement('
                ALTER TABLE concessionaires
                ADD CONSTRAINT concessionaires_initial_reading_check
                CHECK (initial_reading >= 0)
            ');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('concessionaires');
    }
};
