<?php

namespace Tests\Feature;

use App\Models\ConcessionaireClassification;
use App\Models\User;
use App\Models\WaterRate;
use App\Services\WaterRateActivationService;
use App\Services\WaterRateHistoricalRetrievalService;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberFiveTariffLifecycleReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function activeTariff(User $admin): WaterRate
    {
        $classification = ConcessionaireClassification::create([
            'code' => 'RES',
            'name' => 'Residential',
            'status' => 'ACTIVE',
            'created_by' => $admin->id,
        ]);

        $tariff = WaterRate::create([
            'classification_id' => $classification->id,
            'name' => 'Original Residential Tariff',
            'version' => 1,
            'effective_from' => '2027-01-01',
            'effective_until' => null,
            'status' => WaterRate::STATUS_ACTIVE,
            'created_by' => $admin->id,
            'activated_by' => $admin->id,
            'activated_at' => now(),
        ]);

        $tariff->tiers()->create([
            'tier_order' => 1,
            'lower_bound' => '0.000',
            'upper_bound' => null,
            'rate_per_m3' => '15.0000',
        ]);

        return $tariff;
    }

    private function replacementData(
        WaterRate $previous,
        string $effectiveFrom
    ): array {
        return [
            'classification_id' => $previous->classification_id,
            'name' => 'Replacement Residential Tariff',
            'effective_from' => $effectiveFrom,
            'tiers' => [
                [
                    'tier_order' => 1,
                    'lower_bound' => '0.000',
                    'upper_bound' => null,
                    'rate_per_m3' => '20.0000',
                ],
            ],
        ];
    }

    public function test_replacement_workflow_preserves_historical_tariff(): void
    {
        CarbonImmutable::setTestNow(
            CarbonImmutable::parse('2027-02-15 10:00:00', 'UTC')
        );

        $admin = User::factory()->admin()->create();

        $previous = $this->activeTariff($admin);

        $this->actingAs($admin)
            ->post(
                route('water-rates.store'),
                $this->replacementData($previous, '2027-03-01')
            )
            ->assertRedirect(route('water-rates.index'))
            ->assertSessionHasNoErrors();

        $replacement = WaterRate::query()
            ->where('classification_id', $previous->classification_id)
            ->where('version', 2)
            ->firstOrFail();

        $this->assertSame(
            WaterRate::STATUS_DRAFT,
            $replacement->status
        );

        $this->put(
            route('water-rates.update', $replacement),
            $this->replacementData($previous, '2027-04-01')
        )
            ->assertRedirect(route('water-rates.index'))
            ->assertSessionHasNoErrors();

        $this->post(
            route('water-rates.activate', $replacement)
        )
            ->assertRedirect(route('water-rates.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame(
            WaterRate::STATUS_SCHEDULED,
            $replacement->fresh()->status
        );

        $this->assertSame(
            WaterRate::STATUS_ACTIVE,
            $previous->fresh()->status
        );

        $this->assertNull(
            $previous->fresh()->effective_until
        );

        CarbonImmutable::setTestNow(
            CarbonImmutable::parse(
                '2027-03-31 16:00:00',
                'UTC'
            )
        );

        $count = app(WaterRateActivationService::class)
            ->activateDueScheduled();

        $this->assertSame(1, $count);

        $this->assertSame(
            WaterRate::STATUS_SUPERSEDED,
            $previous->fresh()->status
        );

        $this->assertSame(
            '2027-04-01',
            $previous->fresh()->effective_until->format('Y-m-d')
        );

        $this->assertSame(
            WaterRate::STATUS_ACTIVE,
            $replacement->fresh()->status
        );

        $resolver = app(WaterRateHistoricalRetrievalService::class);

        $historical = $resolver->findApplicable(
            $previous->classification_id,
            '2027-03-31'
        );

        $current = $resolver->findApplicable(
            $previous->classification_id,
            '2027-04-01'
        );

        $this->assertSame($previous->id, $historical->id);

        $this->assertSame($replacement->id, $current->id);

        $this->assertSame(
            '15.0000',
            $historical->tiers->first()->rate_per_m3
        );

        $this->assertSame(
            '20.0000',
            $current->tiers->first()->rate_per_m3
        );
    }

    public function test_replacement_cannot_start_on_same_date_as_active_tariff(): void
    {
        $admin = User::factory()->admin()->create();

        $previous = $this->activeTariff($admin);

        $this->actingAs($admin)
            ->from(route('water-rates.create'))
            ->post(
                route('water-rates.store'),
                $this->replacementData($previous, '2027-01-01')
            )
            ->assertSessionHasErrors('effective_from');

        $this->assertDatabaseCount('water_rates', 1);
    }

    public function test_scheduled_tariff_blocks_overlapping_replacement_draft(): void
    {
        CarbonImmutable::setTestNow(
            CarbonImmutable::parse('2027-02-15 10:00:00', 'UTC')
        );

        $admin = User::factory()->admin()->create();

        $previous = $this->activeTariff($admin);

        $this->actingAs($admin)
            ->post(
                route('water-rates.store'),
                $this->replacementData($previous, '2027-03-01')
            )
            ->assertSessionHasNoErrors();

        $replacement = WaterRate::query()
            ->where('version', 2)
            ->firstOrFail();

        $this->post(
            route('water-rates.activate', $replacement)
        )->assertSessionHasNoErrors();

        $this->from(route('water-rates.create'))
            ->post(
                route('water-rates.store'),
                $this->replacementData($previous, '2027-04-01')
            )
            ->assertSessionHasErrors('effective_from');

        $this->assertDatabaseCount('water_rates', 2);
    }

    public function test_master_seeder_preserves_modified_classifications(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount(
            'concessionaire_classifications',
            4
        );

        $classification = ConcessionaireClassification::query()
            ->where('code', 'RES')
            ->firstOrFail();

        $originalCreator = $classification->created_by;

        $classification->update([
            'name' => 'Updated Residential',
            'description' => 'Custom classification description.',
            'status' => 'INACTIVE',
        ]);

        $this->seed(DatabaseSeeder::class);

        $classification->refresh();

        $this->assertDatabaseCount(
            'concessionaire_classifications',
            4
        );

        $this->assertSame(
            'Updated Residential',
            $classification->name
        );

        $this->assertSame(
            'Custom classification description.',
            $classification->description
        );

        $this->assertSame(
            'INACTIVE',
            $classification->status
        );

        $this->assertSame(
            $originalCreator,
            $classification->created_by
        );
    }
}
