<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('water_rate_tiers', function (Blueprint $table) {
            $table->id();

            $table->foreignId('water_rate_id')
                ->constrained('water_rates')
                ->cascadeOnDelete();

            $table->integer('tier_order');

            $table->decimal('lower_bound', 14, 3);
            $table->decimal('upper_bound', 14, 3)->nullable();

            $table->decimal('rate_per_m3', 12, 4);

            $table->timestampsTz();

            $table->unique(
                ['water_rate_id', 'tier_order'],
                'water_rate_tiers_rate_order_unique'
            );

            $table->index('water_rate_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('
                ALTER TABLE water_rate_tiers
                ADD CONSTRAINT water_rate_tiers_order_check
                CHECK (tier_order > 0)
            ');

            DB::statement('
                ALTER TABLE water_rate_tiers
                ADD CONSTRAINT water_rate_tiers_lower_bound_check
                CHECK (lower_bound >= 0)
            ');

            DB::statement('
                ALTER TABLE water_rate_tiers
                ADD CONSTRAINT water_rate_tiers_upper_bound_check
                CHECK (
                    upper_bound IS NULL
                    OR upper_bound > lower_bound
                )
            ');

            DB::statement('
                ALTER TABLE water_rate_tiers
                ADD CONSTRAINT water_rate_tiers_rate_check
                CHECK (rate_per_m3 >= 0)
            ');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('water_rate_tiers');
    }
};
