<?php

namespace App\Console\Commands;

use App\Services\WaterRateActivationService;
use Illuminate\Console\Command;

class ActivateDueWaterRates extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'water-rates:activate-due';

    /**
     * The console command description.
     */
    protected $description = 'Automatically activate scheduled water tariffs whose effective dates have arrived.';

    /**
     * Execute the console command.
     */
    public function handle(
        WaterRateActivationService $activationService
    ): int {
        $this->info('Checking scheduled water tariffs...');

        $activatedCount = $activationService->activateDueScheduled();

        if ($activatedCount === 0) {
            $this->info('No scheduled water tariffs are due for activation.');

            return self::SUCCESS;
        }

        $this->info(
            "Successfully activated {$activatedCount} water tariff(s)."
        );

        return self::SUCCESS;
    }
}
