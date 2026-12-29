<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meter_readings', function (Blueprint $table): void {
            $table->unsignedBigInteger('regular_segment_id')->default(0);
        });

        DB::statement('DROP INDEX IF EXISTS meter_readings_unique_effective_regular');
        DB::statement("CREATE UNIQUE INDEX meter_readings_unique_effective_regular ON meter_readings (meter_number, billing_period, regular_segment_id) WHERE reading_type = 'REGULAR' AND status <> 'VOIDED'");
    }

    public function down(): void
    {
        // Do not collapse distinct historical readings on rollback.
        if (DB::table('meter_readings')->where('reading_type', 'REGULAR')->where('status', '!=', 'VOIDED')
            ->groupBy('meter_number', 'billing_period')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Cannot remove lifecycle segments while distinct effective readings exist.');
        }
        DB::statement('DROP INDEX IF EXISTS meter_readings_unique_effective_regular');
        DB::statement("CREATE UNIQUE INDEX meter_readings_unique_effective_regular ON meter_readings (meter_number, billing_period) WHERE reading_type = 'REGULAR' AND status <> 'VOIDED'");
        Schema::table('meter_readings', fn (Blueprint $table) => $table->dropColumn('regular_segment_id'));
    }
};
