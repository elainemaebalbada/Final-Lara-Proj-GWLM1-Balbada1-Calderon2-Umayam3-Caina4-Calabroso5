
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classification_histories', function (Blueprint $table) {
            $table->id();

            // Member 2: Concessionaire meter number.
            $table->string('meter_number', 50);

            $table->foreign('meter_number')
                ->references('meter_number')
                ->on('concessionaires')
                ->restrictOnDelete();

            // Previous classification; null for initial assignment.
            $table->foreignId('previous_classification_id')
                ->nullable()
                ->constrained('concessionaire_classifications')
                ->restrictOnDelete();

            // Newly assigned classification.
            $table->foreignId('new_classification_id')
                ->constrained('concessionaire_classifications')
                ->restrictOnDelete();

            // First day of the effective billing month.
            $table->date('effective_period');

            $table->text('reason');

            // Administrator who authorized the assignment.
            $table->foreignId('authorized_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestampsTz();

            $table->unique(
                ['meter_number', 'effective_period'],
                'classification_histories_meter_period_unique'
            );

            $table->index('previous_classification_id');
            $table->index('new_classification_id');
        });

        // PostgreSQL-specific constraints.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('
                ALTER TABLE classification_histories
                ADD CONSTRAINT classification_histories_different_class_check
                CHECK (
                    previous_classification_id IS NULL
                    OR previous_classification_id <> new_classification_id
                )
            ');

            DB::statement('
                ALTER TABLE classification_histories
                ADD CONSTRAINT classification_histories_period_check
                CHECK (
                    EXTRACT(DAY FROM effective_period) = 1
                )
            ');
        }

        // Preserve the initial classification of existing meters.
        $now = now();

        $concessionaires = DB::table('concessionaires')
            ->orderBy('meter_number')
            ->get([
                'meter_number',
                'classification_id',
                'installation_date',
                'registered_by',
            ]);

        foreach ($concessionaires as $concessionaire) {
            DB::table('classification_histories')->insert([
                'meter_number' => $concessionaire->meter_number,
                'previous_classification_id' => null,
                'new_classification_id' => $concessionaire->classification_id,
                'effective_period' => date(
                    'Y-m-01',
                    strtotime($concessionaire->installation_date)
                ),
                'reason' => 'Initial classification recorded from concessionaire registration.',
                'authorized_by' => $concessionaire->registered_by,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('classification_histories');
    }
};
