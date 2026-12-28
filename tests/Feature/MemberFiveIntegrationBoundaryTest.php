<?php

namespace Tests\Feature;

use App\Models\ConcessionaireClassification;
use App\Models\User;
use App\Models\WaterRate;
use App\Services\WaterRateActivationService;
use App\Services\WaterRateTierValidationService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MemberFiveIntegrationBoundaryTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function classification(
        User $admin
    ): ConcessionaireClassification {
        return ConcessionaireClassification::create([
            'code' => 'RES',
            'name' => 'Residential',
            'status' => 'ACTIVE',
            'created_by' => $admin->id,
        ]);
    }

    private function tariff(
        User $admin
    ): WaterRate {
        $classification = $this->classification($admin);

        $tariff = WaterRate::create([
            'classification_id' => $classification->id,
            'name' => 'Residential Tariff',
            'version' => 1,
            'effective_from' => '2027-03-01',
            'effective_until' => null,
            'status' => WaterRate::STATUS_DRAFT,
            'created_by' => $admin->id,
        ]);

        $tariff->tiers()->create([
            'tier_order' => 1,
            'lower_bound' => '0.000',
            'upper_bound' => null,
            'rate_per_m3' => '15.0000',
        ]);

        return $tariff;
    }

    public function test_staff_can_view_classifications_but_cannot_manage_them(): void
    {
        $admin = User::factory()->admin()->create();

        $classification = $this->classification($admin);

        $employees = [
            User::factory()->collector()->create(),
            User::factory()->treasurer()->create(),
            User::factory()->meterReader()->create(),
        ];

        foreach ($employees as $employee) {
            $this->actingAs($employee)
                ->get(route('classifications.index'))
                ->assertOk()
                ->assertSee('Residential')
                ->assertDontSee('Add Classification');

            $this->get(route('classifications.create'))
                ->assertForbidden();

            $this->post(route('classifications.store'), [])
                ->assertForbidden();

            $this->get(route('classifications.edit', $classification))
                ->assertForbidden();

            $this->patch(
                route('classifications.toggle-status', $classification)
            )->assertForbidden();

            $this->get(route('classifications.history'))
                ->assertForbidden();
        }
    }

    public function test_treasurer_has_read_only_tariff_access(): void
    {
        $admin = User::factory()->admin()->create();

        $tariff = $this->tariff($admin);

        $treasurer = User::factory()->treasurer()->create();

        $this->actingAs($treasurer)
            ->get(route('water-rates.index'))
            ->assertOk()
            ->assertSee('Residential Tariff')
            ->assertDontSee('Add Water Tariff');

        $this->get(route('water-rates.create'))
            ->assertForbidden();

        $this->post(route('water-rates.store'), [])
            ->assertForbidden();

        $this->get(route('water-rates.edit', $tariff))
            ->assertForbidden();

        $this->put(route('water-rates.update', $tariff), [])
            ->assertForbidden();

        $this->post(route('water-rates.activate', $tariff))
            ->assertForbidden();

        $this->delete(route('water-rates.destroy', $tariff))
            ->assertForbidden();
    }

    public function test_other_staff_cannot_view_tariffs(): void
    {
        $employees = [
            User::factory()->collector()->create(),
            User::factory()->meterReader()->create(),
        ];

        foreach ($employees as $employee) {
            $this->actingAs($employee)
                ->get(route('water-rates.index'))
                ->assertForbidden();
        }
    }

    public function test_tariff_activates_on_manila_effective_date(): void
    {
        CarbonImmutable::setTestNow(
            CarbonImmutable::parse(
                '2027-02-28 16:00:00',
                'UTC'
            )
        );

        $admin = User::factory()->admin()->create();

        $tariff = $this->tariff($admin);

        $result = app(WaterRateActivationService::class)
            ->activate($tariff, $admin);

        $this->assertSame(
            WaterRate::STATUS_ACTIVE,
            $result->status
        );

        $this->assertSame(
            $admin->id,
            $result->activated_by
        );

        $this->assertSame(
            '2027-02-28 16:00:00',
            $result->activated_at
                ->setTimezone('UTC')
                ->format('Y-m-d H:i:s')
        );
    }

    public function test_scheduled_tariff_activates_at_manila_midnight(): void
    {
        $before = CarbonImmutable::parse(
            '2027-02-28 15:59:59',
            'UTC'
        );

        CarbonImmutable::setTestNow($before);

        $admin = User::factory()->admin()->create();

        $tariff = $this->tariff($admin);

        $service = app(WaterRateActivationService::class);

        $service->activate($tariff, $admin);

        $this->assertSame(
            WaterRate::STATUS_SCHEDULED,
            $tariff->fresh()->status
        );

        $this->assertSame(
            0,
            $service->activateDueScheduled($before)
        );

        $midnight = $before->addSecond();

        CarbonImmutable::setTestNow($midnight);

        $this->assertSame(
            1,
            $service->activateDueScheduled($midnight)
        );

        $this->assertSame(
            WaterRate::STATUS_ACTIVE,
            $tariff->fresh()->status
        );

        $this->assertSame(
            0,
            $service->activateDueScheduled($midnight)
        );
    }

    public function test_excessive_consumption_precision_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        app(WaterRateTierValidationService::class)->validate([
            [
                'tier_order' => 1,
                'lower_bound' => '0.0001',
                'upper_bound' => null,
                'rate_per_m3' => '15.0000',
            ],
        ]);
    }

    public function test_excessive_rate_precision_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        app(WaterRateTierValidationService::class)->validate([
            [
                'tier_order' => 1,
                'lower_bound' => '0.000',
                'upper_bound' => null,
                'rate_per_m3' => '15.12345',
            ],
        ]);
    }

    public function test_valid_decimal_precision_is_preserved(): void
    {
        $tiers = app(WaterRateTierValidationService::class)->validate([
            [
                'tier_order' => 1,
                'lower_bound' => '0.000',
                'upper_bound' => '10.125',
                'rate_per_m3' => '15.1234',
            ],
            [
                'tier_order' => 2,
                'lower_bound' => '10.125',
                'upper_bound' => null,
                'rate_per_m3' => '20.1234',
            ],
        ]);

        $this->assertCount(2, $tiers);

        $this->assertSame('10.125', $tiers[0]['upper_bound']);

        $this->assertSame('15.1234', $tiers[0]['rate_per_m3']);
    }
}
