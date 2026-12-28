<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bill_rate_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bill_id')->constrained()->restrictOnDelete();
            $table->foreignId('tier_id')->constrained('water_rate_tiers')->restrictOnDelete();
            $table->integer('tier_order');
            $table->decimal('lower_bound', 14, 3);
            $table->decimal('upper_bound', 14, 3)->nullable();
            $table->decimal('quantity', 14, 3);
            $table->decimal('rate', 12, 4);
            $table->decimal('unrounded_charge', 26, 7);
            $table->decimal('display_charge', 14, 2);
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['bill_id', 'tier_order']);
            $table->index('tier_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE bill_rate_details ADD CONSTRAINT bill_rate_details_bounds_check CHECK (tier_order > 0 AND lower_bound >= 0 AND (upper_bound IS NULL OR upper_bound > lower_bound))');
            DB::statement('ALTER TABLE bill_rate_details ADD CONSTRAINT bill_rate_details_charge_check CHECK (quantity >= 0 AND rate >= 0 AND unrounded_charge = quantity * rate AND display_charge = ROUND(unrounded_charge, 2))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bill_rate_details');
    }
};
