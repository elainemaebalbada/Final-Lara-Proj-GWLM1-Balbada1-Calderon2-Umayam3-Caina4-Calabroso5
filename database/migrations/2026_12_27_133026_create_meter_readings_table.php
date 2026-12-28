<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meter_readings', function (Blueprint $table) {

            $table->id();

            // Meter identity.
            // String FK preserves leading zeros.
            $table->string('meter_number', 50);

            $table->foreign('meter_number')
                ->references('meter_number')
                ->on('concessionaires')
                ->restrictOnDelete();

            // Billing period is stored as the first day
            // of the applicable month.
            $table->date('billing_period')->nullable();

            // Reading classification.
            $table->string('reading_type', 30);

            // Previous reading reference.
            $table->foreignId('previous_reading_id')
                ->nullable()
                ->constrained('meter_readings')
                ->restrictOnDelete();

            // Actual meter measurements.
            $table->decimal('previous_reading', 14, 3)
                ->nullable();

            $table->decimal('current_reading', 14, 3);

            $table->decimal('consumption', 14, 3)
                ->nullable();

            // Actual observation date.
            $table->date('reading_date');

            // Workflow status.
            $table->string('status', 20)
                ->default('DRAFT');

            // Abnormal consumption flag.
            $table->boolean('is_abnormal')
                ->default(false);

            // Additional remarks.
            $table->text('remarks')->nullable();

            // Employee attribution.
            $table->foreignId('recorded_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->foreignId('verified_by')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestampTz('verified_at')->nullable();

            $table->timestampsTz();

            // Query indexes.
            $table->index([
                'meter_number',
                'billing_period',
            ]);

            $table->index('reading_type');
            $table->index('status');
            $table->index('reading_date');
            $table->index('is_abnormal');
        });

        /*
         * PostgreSQL database constraints.
         */
        if (DB::getDriverName() === 'pgsql') {

            DB::statement("
                ALTER TABLE meter_readings
                ADD CONSTRAINT meter_readings_type_check
                CHECK (
                    reading_type IN (
                        'INITIAL',
                        'REGULAR',
                        'REPLACEMENT_FINAL',
                        'OWNERSHIP_TRANSFER',
                        'DISCONNECTION_FINAL',
                        'RECONNECTION',
                        'CLOSURE_FINAL',
                        'RECOVERY'
                    )
                )
            ");

            DB::statement("
                ALTER TABLE meter_readings
                ADD CONSTRAINT meter_readings_status_check
                CHECK (
                    status IN (
                        'DRAFT',
                        'SUBMITTED',
                        'FLAGGED',
                        'BILLED',
                        'VOIDED'
                    )
                )
            ");

            DB::statement("
                ALTER TABLE meter_readings
                ADD CONSTRAINT meter_readings_current_nonnegative
                CHECK (current_reading >= 0)
            ");

            DB::statement("
                ALTER TABLE meter_readings
                ADD CONSTRAINT meter_readings_previous_nonnegative
                CHECK (
                    previous_reading IS NULL
                    OR previous_reading >= 0
                )
            ");

            DB::statement("
                ALTER TABLE meter_readings
                ADD CONSTRAINT meter_readings_consumption_nonnegative
                CHECK (
                    consumption IS NULL
                    OR consumption >= 0
                )
            ");

            /*
             * Only one effective regular reading per
             * meter and billing period.
             *
             * A voided record does not block a replacement.
             */
            DB::statement("
                CREATE UNIQUE INDEX meter_readings_unique_effective_regular
                ON meter_readings (meter_number, billing_period)
                WHERE reading_type = 'REGULAR'
                AND status <> 'VOIDED'
            ");
        }

        /*
         * SQLite-compatible partial unique index
         * for feature testing.
         */
        if (DB::getDriverName() === 'sqlite') {
            DB::statement("
                CREATE UNIQUE INDEX meter_readings_unique_effective_regular
                ON meter_readings (meter_number, billing_period)
                WHERE reading_type = 'REGULAR'
                AND status <> 'VOIDED'
            ");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('meter_readings');
    }
};
