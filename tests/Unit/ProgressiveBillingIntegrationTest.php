<?php

namespace Tests\Unit;

use App\Services\ProgressiveWaterRateCalculationService;
use InvalidArgumentException;
use Tests\TestCase;

class ProgressiveBillingIntegrationTest extends TestCase
{
    private function tiers(): array
    {
        return [
            ['tier_order' => 1, 'lower_bound' => '0.000', 'upper_bound' => '10.000', 'rate_per_m3' => '15.0000'],
            ['tier_order' => 2, 'lower_bound' => '10.000', 'upper_bound' => '20.000', 'rate_per_m3' => '20.0000'],
            ['tier_order' => 3, 'lower_bound' => '20.000', 'upper_bound' => '30.000', 'rate_per_m3' => '25.0000'],
            ['tier_order' => 4, 'lower_bound' => '30.000', 'upper_bound' => null, 'rate_per_m3' => '30.0000'],
        ];
    }

    public function test_catch_up_expands_eligible_period_tier_capacities(): void
    {
        $result = app(ProgressiveWaterRateCalculationService::class)->calculate('40.000', $this->tiers(), 2);

        $this->assertSame('700.00', $result['total']);
        $this->assertSame('700.0000000', $result['total_before_rounding']);
        $this->assertSame(['20.000', '20.000'], array_column($result['breakdown'], 'quantity'));
        $this->assertSame('20.000', $result['breakdown'][0]['upper_bound']);
    }

    public function test_ownership_segments_share_progressive_tiers(): void
    {
        $service = app(ProgressiveWaterRateCalculationService::class);
        $first = $service->calculate('12.000', $this->tiers());
        $second = $service->calculate('8.000', $this->tiers(), 1, '12.000');

        $this->assertSame('190.00', $first['total']);
        $this->assertSame('160.00', $second['total']);
        $this->assertSame([2], array_column($second['breakdown'], 'tier_order'));
        $this->assertSame('8.000', $second['breakdown'][0]['quantity']);
    }

    public function test_seven_decimal_rounding_adjustment_is_preserved(): void
    {
        $result = app(ProgressiveWaterRateCalculationService::class)->calculate('18.525', $this->tiers());

        $this->assertSame('320.50', $result['total']);
        $this->assertSame('320.5000000', $result['total_before_rounding']);
        $this->assertSame('0.0000000', $result['rounding_adjustment']);

        $small = app(ProgressiveWaterRateCalculationService::class)->calculate('0.001', $this->tiers());
        $this->assertSame('0.02', $small['total']);
        $this->assertSame('0.0050000', $small['rounding_adjustment']);
    }

    public function test_zero_consumption_does_not_recharge_prior_tier_consumption(): void
    {
        $result = app(ProgressiveWaterRateCalculationService::class)->calculate('0.000', $this->tiers(), 1, '25.000');

        $this->assertSame('0.00', $result['total']);
        $this->assertSame([], $result['breakdown']);
    }

    public function test_invalid_period_count_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        app(ProgressiveWaterRateCalculationService::class)->calculate('10.000', $this->tiers(), 0);
    }

    public function test_negative_prior_consumption_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        app(ProgressiveWaterRateCalculationService::class)->calculate('10.000', $this->tiers(), 1, '-1.000');
    }
}
