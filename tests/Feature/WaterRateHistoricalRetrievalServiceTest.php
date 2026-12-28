<?php

namespace Tests\Feature;

use App\Models\ConcessionaireClassification;
use App\Models\User;
use App\Models\WaterRate;
use App\Services\WaterRateHistoricalRetrievalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Tests\TestCase;

class WaterRateHistoricalRetrievalServiceTest extends TestCase
{
    use RefreshDatabase;

    private WaterRateHistoricalRetrievalService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new WaterRateHistoricalRetrievalService;
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function classification(
        User $admin,
        string $code = 'RES'
    ): ConcessionaireClassification {
        return ConcessionaireClassification::create([
            'code' => $code,
            'name' => 'Residential '.$code,
            'description' => 'Test classification.',
            'status' => 'ACTIVE',
            'created_by' => $admin->id,
        ]);
    }

    private function createTariff(
        User $admin,
        ConcessionaireClassification $classification,
        array $attributes = []
    ): WaterRate {
        $tariff = WaterRate::create(array_merge([
            'classification_id' => $classification->id,
            'name' => 'Residential Tariff',
            'version' => 1,
            'effective_from' => '2027-01-01',
            'effective_until' => null,
            'status' => WaterRate::STATUS_ACTIVE,
            'description' => 'Historical retrieval test.',
            'created_by' => $admin->id,
            'activated_by' => $admin->id,
            'activated_at' => now(),
        ], $attributes));

        $tariff->tiers()->createMany([
            [
                'tier_order' => 1,
                'lower_bound' => 0,
                'upper_bound' => 10,
                'rate_per_m3' => 15,
            ],
            [
                'tier_order' => 2,
                'lower_bound' => 10,
                'upper_bound' => null,
                'rate_per_m3' => 20,
            ],
        ]);

        return $tariff;
    }

    public function test_retrieves_tariff_applicable_to_billing_date(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $tariff = $this->createTariff(
            $admin,
            $classification
        );

        $result = $this->service->findApplicable(
            $classification->id,
            '2027-02-15'
        );

        $this->assertNotNull($result);
        $this->assertSame($tariff->id, $result->id);
        $this->assertCount(2, $result->tiers);
    }

    public function test_retrieves_superseded_historical_tariff(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $oldTariff = $this->createTariff(
            $admin,
            $classification,
            [
                'version' => 1,
                'effective_from' => '2027-01-01',
                'effective_until' => '2027-03-01',
                'status' => WaterRate::STATUS_SUPERSEDED,
            ]
        );

        $this->createTariff(
            $admin,
            $classification,
            [
                'version' => 2,
                'effective_from' => '2027-03-01',
                'effective_until' => null,
                'status' => WaterRate::STATUS_ACTIVE,
            ]
        );

        $result = $this->service->findApplicable(
            $classification->id,
            '2027-02-15'
        );

        $this->assertNotNull($result);
        $this->assertSame($oldTariff->id, $result->id);
        $this->assertSame(
            WaterRate::STATUS_SUPERSEDED,
            $result->status
        );
    }

    public function test_effective_start_date_is_inclusive(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $tariff = $this->createTariff(
            $admin,
            $classification,
            [
                'effective_from' => '2027-04-01',
            ]
        );

        $result = $this->service->findApplicable(
            $classification->id,
            '2027-04-01'
        );

        $this->assertSame($tariff->id, $result?->id);
    }

    public function test_effective_end_date_is_exclusive(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $this->createTariff(
            $admin,
            $classification,
            [
                'effective_from' => '2027-01-01',
                'effective_until' => '2027-03-01',
                'status' => WaterRate::STATUS_SUPERSEDED,
            ]
        );

        $result = $this->service->findApplicable(
            $classification->id,
            '2027-03-01'
        );

        $this->assertNull($result);
    }

    public function test_draft_tariff_is_not_retrieved(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $this->createTariff(
            $admin,
            $classification,
            [
                'status' => WaterRate::STATUS_DRAFT,
                'activated_by' => null,
                'activated_at' => null,
            ]
        );

        $result = $this->service->findApplicable(
            $classification->id,
            '2027-02-15'
        );

        $this->assertNull($result);
    }

    public function test_scheduled_tariff_is_not_retrieved(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $this->createTariff(
            $admin,
            $classification,
            [
                'status' => WaterRate::STATUS_SCHEDULED,
                'activated_by' => null,
                'activated_at' => null,
            ]
        );

        $result = $this->service->findApplicable(
            $classification->id,
            '2027-02-15'
        );

        $this->assertNull($result);
    }

    public function test_cancelled_tariff_is_not_retrieved(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $this->createTariff(
            $admin,
            $classification,
            [
                'status' => WaterRate::STATUS_CANCELLED,
                'activated_by' => null,
                'activated_at' => null,
            ]
        );

        $result = $this->service->findApplicable(
            $classification->id,
            '2027-02-15'
        );

        $this->assertNull($result);
    }

    public function test_tariff_from_another_classification_is_not_retrieved(): void
    {
        $admin = $this->admin();

        $first = $this->classification($admin, 'RES');
        $second = $this->classification($admin, 'COM');

        $this->createTariff($admin, $first);

        $result = $this->service->findApplicable(
            $second->id,
            '2027-02-15'
        );

        $this->assertNull($result);
    }

    public function test_missing_tariff_returns_null(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $result = $this->service->findApplicable(
            $classification->id,
            '2027-02-15'
        );

        $this->assertNull($result);
    }

    public function test_invalid_billing_date_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->findApplicable(1, '2027-02-30');
    }

    public function test_invalid_date_format_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->findApplicable(1, '02/15/2027');
    }
    public function test_billing_resolution_requires_an_effective_tariff(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);

        $this->expectException(ValidationException::class);
        $this->service->resolveForBillingPeriod($classification->id, '2027-02-01');
    }

    public function test_billing_resolution_rejects_ambiguous_effective_tariffs(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);
        $this->createTariff($admin, $classification, ['version' => 1]);
        $this->createTariff($admin, $classification, ['version' => 2]);

        $this->expectException(ValidationException::class);
        $this->service->resolveForBillingPeriod($classification->id, '2027-02-01');
    }

    public function test_billing_resolution_returns_unique_tariff_with_tiers(): void
    {
        $admin = $this->admin();
        $classification = $this->classification($admin);
        $tariff = $this->createTariff($admin, $classification);

        $result = $this->service->resolveForBillingPeriod($classification->id, '2027-02-01');

        $this->assertSame($tariff->id, $result->id);
        $this->assertCount(2, $result->tiers);
    }

}
