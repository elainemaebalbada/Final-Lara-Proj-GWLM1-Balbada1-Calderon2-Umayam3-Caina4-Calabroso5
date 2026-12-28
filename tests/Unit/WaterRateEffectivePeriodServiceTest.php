<?php

namespace Tests\Unit;

use App\Models\ConcessionaireClassification;
use App\Models\User;
use App\Models\WaterRate;
use App\Services\WaterRateEffectivePeriodService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WaterRateEffectivePeriodServiceTest extends TestCase
{
    use RefreshDatabase;

    private WaterRateEffectivePeriodService $service;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(WaterRateEffectivePeriodService::class);

        $this->admin = User::factory()->admin()->create();
    }

    private function classification(
        string $code
    ): ConcessionaireClassification {
        return ConcessionaireClassification::create([
            'code' => $code,
            'name' => $code.' Classification',
            'description' => 'Test classification.',
            'status' => 'ACTIVE',
            'created_by' => $this->admin->id,
        ]);
    }

    private function tariff(
        ConcessionaireClassification $classification,
        string $effectiveFrom,
        ?string $effectiveUntil,
        string $status = WaterRate::STATUS_ACTIVE
    ): WaterRate {
        return WaterRate::create([
            'classification_id' => $classification->id,
            'name' => 'Test Tariff',
            'version' => 1,
            'effective_from' => $effectiveFrom,
            'effective_until' => $effectiveUntil,
            'status' => $status,
            'description' => 'Tariff used for testing.',
            'created_by' => $this->admin->id,
        ]);
    }

    public function test_overlapping_periods_are_detected(): void
    {
        $classification = $this->classification('RES');

        $this->tariff(
            $classification,
            '2027-01-01',
            '2027-04-01'
        );

        $this->assertTrue(
            $this->service->hasOverlap(
                $classification->id,
                '2027-03-01',
                '2027-06-01'
            )
        );
    }

    public function test_adjacent_periods_are_allowed(): void
    {
        $classification = $this->classification('RES');

        $this->tariff(
            $classification,
            '2027-01-01',
            '2027-03-01'
        );

        $this->assertFalse(
            $this->service->hasOverlap(
                $classification->id,
                '2027-03-01',
                '2027-06-01'
            )
        );
    }

    public function test_different_classifications_can_have_overlapping_periods(): void
    {
        $residential = $this->classification('RES');
        $commercial = $this->classification('COM');

        $this->tariff(
            $residential,
            '2027-01-01',
            '2027-06-01'
        );

        $this->assertFalse(
            $this->service->hasOverlap(
                $commercial->id,
                '2027-02-01',
                '2027-05-01'
            )
        );
    }

    public function test_unlimited_existing_period_blocks_overlapping_tariff(): void
    {
        $classification = $this->classification('RES');

        $this->tariff(
            $classification,
            '2027-01-01',
            null
        );

        $this->assertTrue(
            $this->service->hasOverlap(
                $classification->id,
                '2027-06-01',
                '2027-09-01'
            )
        );
    }

    public function test_cancelled_tariff_does_not_block_new_period(): void
    {
        $classification = $this->classification('RES');

        $this->tariff(
            $classification,
            '2027-01-01',
            '2027-06-01',
            WaterRate::STATUS_CANCELLED
        );

        $this->assertFalse(
            $this->service->hasOverlap(
                $classification->id,
                '2027-02-01',
                '2027-04-01'
            )
        );
    }

    public function test_existing_tariff_can_be_excluded_during_update(): void
    {
        $classification = $this->classification('RES');

        $tariff = $this->tariff(
            $classification,
            '2027-01-01',
            '2027-06-01'
        );

        $this->assertFalse(
            $this->service->hasOverlap(
                $classification->id,
                '2027-02-01',
                '2027-05-01',
                $tariff->id
            )
        );
    }

    public function test_unlimited_candidate_period_detects_future_overlap(): void
    {
        $classification = $this->classification('RES');

        $this->tariff(
            $classification,
            '2027-06-01',
            '2027-09-01'
        );

        $this->assertTrue(
            $this->service->hasOverlap(
                $classification->id,
                '2027-01-01',
                null
            )
        );
    }

    public function test_assert_no_overlap_throws_validation_exception(): void
    {
        $classification = $this->classification('RES');

        $this->tariff(
            $classification,
            '2027-01-01',
            '2027-06-01'
        );

        try {
            $this->service->assertNoOverlap(
                $classification->id,
                '2027-03-01',
                '2027-08-01'
            );

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'effective_from',
                $exception->errors()
            );
        }
    }
}
