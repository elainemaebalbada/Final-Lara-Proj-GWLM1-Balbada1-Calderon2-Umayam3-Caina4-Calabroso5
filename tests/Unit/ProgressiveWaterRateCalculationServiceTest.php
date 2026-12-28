<?php

namespace Tests\Unit;

use App\Services\ProgressiveWaterRateCalculationService;
use App\Services\WaterRateTierValidationService;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Tests\TestCase;

class ProgressiveWaterRateCalculationServiceTest extends TestCase
{
    private ProgressiveWaterRateCalculationService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new ProgressiveWaterRateCalculationService(
            new WaterRateTierValidationService
        );
    }

    private function validTiers(): array
    {
        return [
            [
                'tier_order' => 1,
                'lower_bound' => 0,
                'upper_bound' => 10,
                'rate_per_m3' => 15,
            ],
            [
                'tier_order' => 2,
                'lower_bound' => 10,
                'upper_bound' => 20,
                'rate_per_m3' => 20,
            ],
            [
                'tier_order' => 3,
                'lower_bound' => 20,
                'upper_bound' => 30,
                'rate_per_m3' => 25,
            ],
            [
                'tier_order' => 4,
                'lower_bound' => 30,
                'upper_bound' => null,
                'rate_per_m3' => 30,
            ],
        ];
    }

    public function test_zero_consumption_produces_zero_charge(): void
    {
        $result = $this->service->calculate(0, $this->validTiers());

        $this->assertSame('0.000', $result['consumption']);
        $this->assertSame('0.0000000', $result['total_before_rounding']);
        $this->assertSame('0.00', $result['total']);
        $this->assertSame([], $result['breakdown']);
    }

    public function test_consumption_within_first_tier(): void
    {
        $result = $this->service->calculate(5, $this->validTiers());

        $this->assertSame('75.00', $result['total']);
        $this->assertCount(1, $result['breakdown']);
        $this->assertSame('5.000', $result['breakdown'][0]['quantity']);
    }

    public function test_exact_first_tier_boundary(): void
    {
        $result = $this->service->calculate(10, $this->validTiers());

        $this->assertSame('150.00', $result['total']);
        $this->assertCount(1, $result['breakdown']);
    }

    public function test_exact_second_tier_boundary(): void
    {
        $result = $this->service->calculate(20, $this->validTiers());

        $this->assertSame('350.00', $result['total']);
        $this->assertCount(2, $result['breakdown']);
    }

    public function test_exact_third_tier_boundary(): void
    {
        $result = $this->service->calculate(30, $this->validTiers());

        $this->assertSame('600.00', $result['total']);
        $this->assertCount(3, $result['breakdown']);
    }

    public function test_consumption_spanning_multiple_tiers(): void
    {
        $result = $this->service->calculate(25, $this->validTiers());

        $this->assertSame('475.00', $result['total']);

        $this->assertSame(
            ['10.000', '10.000', '5.000'],
            array_column($result['breakdown'], 'quantity')
        );
    }

    public function test_consumption_above_thirty_cubic_meters(): void
    {
        $result = $this->service->calculate(40, $this->validTiers());

        $this->assertSame('900.00', $result['total']);

        $this->assertSame(
            ['10.000', '10.000', '10.000', '10.000'],
            array_column($result['breakdown'], 'quantity')
        );
    }

    public function test_decimal_consumption_is_calculated(): void
    {
        $result = $this->service->calculate(
            '12.500',
            $this->validTiers()
        );

        $this->assertSame('200.00', $result['total']);
        $this->assertSame('2.500', $result['breakdown'][1]['quantity']);
    }

    public function test_final_charge_is_rounded_half_up(): void
    {
        $tiers = [
            [
                'tier_order' => 1,
                'lower_bound' => 0,
                'upper_bound' => null,
                'rate_per_m3' => 1.2345,
            ],
        ];

        $result = $this->service->calculate('1.000', $tiers);

        $this->assertSame('1.2345000', $result['total_before_rounding']);
        $this->assertSame('1.23', $result['total']);
    }

    public function test_multiple_tier_charges_are_summed_before_rounding(): void
    {
        $tiers = [
            [
                'tier_order' => 1,
                'lower_bound' => 0,
                'upper_bound' => 1,
                'rate_per_m3' => 0.0025,
            ],
            [
                'tier_order' => 2,
                'lower_bound' => 1,
                'upper_bound' => null,
                'rate_per_m3' => 0.0025,
            ],
        ];

        $result = $this->service->calculate('2.000', $tiers);

        $this->assertSame('0.0050000', $result['total_before_rounding']);
        $this->assertSame('0.01', $result['total']);
        $this->assertCount(2, $result['breakdown']);
    }

    public function test_small_decimal_consumption_is_preserved(): void
    {
        $result = $this->service->calculate(
            '0.001',
            $this->validTiers()
        );

        $this->assertSame('0.001', $result['consumption']);
        $this->assertSame('0.0150000', $result['total_before_rounding']);
        $this->assertSame('0.02', $result['total']);
    }

    public function test_zero_rate_produces_zero_charge(): void
    {
        $tiers = [
            [
                'tier_order' => 1,
                'lower_bound' => 0,
                'upper_bound' => null,
                'rate_per_m3' => 0,
            ],
        ];

        $result = $this->service->calculate(10, $tiers);

        $this->assertSame('0.00', $result['total']);
        $this->assertSame('0.0000000', $result['total_before_rounding']);
    }

    public function test_exact_half_cent_is_rounded_up(): void
    {
        $tiers = [
            [
                'tier_order' => 1,
                'lower_bound' => 0,
                'upper_bound' => null,
                'rate_per_m3' => 0.0050,
            ],
        ];

        $result = $this->service->calculate(1, $tiers);

        $this->assertSame('0.0050000', $result['total_before_rounding']);
        $this->assertSame('0.01', $result['total']);
    }

    public function test_negative_consumption_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->calculate(-1, $this->validTiers());
    }

    public function test_excessive_consumption_precision_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->calculate('1.1234', $this->validTiers());
    }

    public function test_invalid_tier_structure_is_rejected(): void
    {
        $tiers = $this->validTiers();
        $tiers[1]['lower_bound'] = 12;

        $this->expectException(ValidationException::class);

        $this->service->calculate(15, $tiers);
    }
}
