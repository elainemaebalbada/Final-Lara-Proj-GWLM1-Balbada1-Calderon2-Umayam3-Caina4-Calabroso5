<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // The baseline registration implementation never changed classification
        // in its edit route. Preserve that recorded assignment only for meters
        // with no history at all. Do not infer missing links in an existing chain.
        DB::table('concessionaires')
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('classification_histories')
                    ->whereColumn('classification_histories.meter_number', 'concessionaires.meter_number');
            })
            ->chunkById(200, function ($meters) {
                foreach ($meters as $meter) {
                    DB::table('classification_histories')->insert([
                        'meter_number' => $meter->meter_number,
                        'previous_classification_id' => null,
                        'new_classification_id' => $meter->classification_id,
                        'effective_period' => substr($meter->installation_date, 0, 7).'-01',
                        'reason' => 'Initial classification recovered from existing registration.',
                        'authorized_by' => $meter->registered_by,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }, 'meter_number');
    }

    public function down(): void
    {
        // Forward-only historical data repair. Never delete classification history
        // that may subsequently be referenced by financial records.
    }
};
