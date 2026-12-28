<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WaterServicesNavigationTest extends TestCase
{
    use RefreshDatabase;

    public static function employeeRoles(): array
    {
        return [
            'administrator' => ['admin', true, true],
            'collector' => ['collector', false, false],
            'treasurer' => ['treasurer', true, true],
            'meter reader' => ['meterReader', true, false],
        ];
    }

    #[DataProvider('employeeRoles')]
    public function test_water_services_navigation_matches_employee_permissions(
        string $factory,
        bool $canReadWaterOperations,
        bool $canViewTariffs
    ): void {
        $employee = User::factory()->{$factory}()->create();

        $response = $this->actingAs($employee)
            ->get(route('dashboard'));

        $response->assertOk();

        $links = [
            ['Concessionaires', 'concessionaires.index', true],
            ['Service Connections', 'service-connections.index', true],
            ['Meter Readings', 'meter-readings.index', $canReadWaterOperations],
            ['Meter Issues', 'meter-issues.index', $canReadWaterOperations],
            ['Meter Replacements', 'meter-replacements.index', $canReadWaterOperations],
            ['Classifications', 'classifications.index', true],
            ['Water Tariffs', 'water-rates.index', $canViewTariffs],
        ];

        foreach ($links as [$label, $route, $visible]) {
            if ($visible) {
                $response->assertSee('aria-label="' . $label . '"', false);
                $response->assertSee('href="' . route($route) . '"', false);
            } else {
                $response->assertDontSee('aria-label="' . $label . '"', false);
            }
        }
    }
}