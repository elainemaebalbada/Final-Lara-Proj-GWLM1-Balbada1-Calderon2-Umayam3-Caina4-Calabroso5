<?php

namespace Tests\Unit;

use App\Services\WaterRateTierValidationService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WaterRateTierValidationServiceTest extends TestCase
{
    private WaterRateTierValidationService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new WaterRateTierValidationService;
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

    public function test_valid_progressive_tiers_are_accepted(): void
    {
        $tiers = $this->service->validate($this->validTiers());

        $this->assertCount(4, $tiers);
        $this->assertSame(
            [1, 2, 3, 4],
            array_column($tiers, 'tier_order')
        );
    }

    public function test_tiers_are_sorted_by_tier_order(): void
    {
        $tiers = $this->validTiers();

        $tiers = [
            $tiers[2],
            $tiers[0],
            $tiers[3],
            $tiers[1],
        ];

        $result = $this->service->validate($tiers);

        $this->assertSame(
            [1, 2, 3, 4],
            array_column($result, 'tier_order')
        );
    }

    public function test_empty_tier_list_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->service->validate([]);
    }

    public function test_first_tier_must_start_at_zero(): void
    {
        $tiers = $this->validTiers();
        $tiers[0]['lower_bound'] = 1;

        $this->expectException(ValidationException::class);

        $this->service->validate($tiers);
    }

    public function test_non_contiguous_tiers_are_rejected(): void
    {
        $tiers = $this->validTiers();
        $tiers[1]['lower_bound'] = 12;

        $this->expectException(ValidationException::class);

        $this->service->validate($tiers);
    }

    public function test_overlapping_tiers_are_rejected(): void
    {
        $tiers = $this->validTiers();
        $tiers[1]['lower_bound'] = 9;

        $this->expectException(ValidationException::class);

        $this->service->validate($tiers);
    }

    public function test_upper_bound_must_exceed_lower_bound(): void
    {
        $tiers = $this->validTiers();
        $tiers[1]['upper_bound'] = 10;

        $this->expectException(ValidationException::class);

        $this->service->validate($tiers);
    }

    public function test_decreasing_rates_are_rejected(): void
    {
        $tiers = $this->validTiers();
        $tiers[2]['rate_per_m3'] = 18;

        $this->expectException(ValidationException::class);

        $this->service->validate($tiers);
    }

    public function test_non_final_tier_cannot_have_unlimited_upper_bound(): void
    {
        $tiers = $this->validTiers();
        $tiers[1]['upper_bound'] = null;

        $this->expectException(ValidationException::class);

        $this->service->validate($tiers);
    }

    public function test_final_tier_must_have_unlimited_upper_bound(): void
    {
        $tiers = $this->validTiers();
        $tiers[3]['upper_bound'] = 40;

        $this->expectException(ValidationException::class);

        $this->service->validate($tiers);
    }

    public function test_tier_order_must_be_sequential(): void
    {
        $tiers = $this->validTiers();
        $tiers[1]['tier_order'] = 3;

        $this->expectException(ValidationException::class);

        $this->service->validate($tiers);
    }

    public function test_negative_rates_are_rejected(): void
    {
        $tiers = $this->validTiers();
        $tiers[0]['rate_per_m3'] = -1;

        $this->expectException(ValidationException::class);

        $this->service->validate($tiers);
    }
}
