<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('water_rates', function (Blueprint $table) {
            $table->id();

            $table->foreignId('classification_id')
                ->constrained('concessionaire_classifications')
                ->restrictOnDelete();

            $table->string('name', 150);
            $table->integer('version');

            $table->date('effective_from');
            $table->date('effective_until')->nullable();

            $table->string('status', 20)->default('DRAFT');

            $table->text('description')->nullable();

            $table->foreignId('created_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->foreignId('activated_by')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestampTz('activated_at')->nullable();

            $table->timestampsTz();

            $table->unique(
                ['classification_id', 'version'],
                'water_rates_classification_version_unique'
            );

            $table->index(
                ['classification_id', 'effective_from'],
                'water_rates_classification_effective_index'
            );

            $table->index('status');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('
                ALTER TABLE water_rates
                ADD CONSTRAINT water_rates_version_check
                CHECK (version > 0)
            ');

            DB::statement("
                ALTER TABLE water_rates
                ADD CONSTRAINT water_rates_status_check
                CHECK (
                    status IN (
                        'DRAFT',
                        'SCHEDULED',
                        'ACTIVE',
                        'SUPERSEDED',
                        'CANCELLED'
                    )
                )
            ");

            DB::statement('
                ALTER TABLE water_rates
                ADD CONSTRAINT water_rates_effective_from_month_check
                CHECK (
                    EXTRACT(DAY FROM effective_from) = 1
                )
            ');

            DB::statement('
                ALTER TABLE water_rates
                ADD CONSTRAINT water_rates_effective_until_month_check
                CHECK (
                    effective_until IS NULL
                    OR EXTRACT(DAY FROM effective_until) = 1
                )
            ');

            DB::statement('
                ALTER TABLE water_rates
                ADD CONSTRAINT water_rates_effective_period_check
                CHECK (
                    effective_until IS NULL
                    OR effective_until > effective_from
                )
            ');

            DB::statement('
                ALTER TABLE water_rates
                ADD CONSTRAINT water_rates_activation_metadata_check
                CHECK (
                    (
                        activated_by IS NULL
                        AND activated_at IS NULL
                    )
                    OR
                    (
                        activated_by IS NOT NULL
                        AND activated_at IS NOT NULL
                    )
                )
            ');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('water_rates');
    }
};
