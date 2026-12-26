<?php

namespace Tests\Feature;

use App\Enums\ConnectionStatus;
use App\Enums\MeterStatus;
use App\Models\ClassificationHistory;
use App\Models\Concessionaire;
use App\Models\ConcessionaireClassification;
use App\Models\ServiceConnection;
use App\Models\User;
use App\Services\ClassificationHistoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ClassificationHistoryServiceTest extends TestCase
{
    use RefreshDatabase;

    private ClassificationHistoryService $historyService;

    private User $admin;

    private ConcessionaireClassification $residential;

    private ConcessionaireClassification $commercial;

    protected function setUp(): void
    {
        parent::setUp();

        $this->historyService = app(ClassificationHistoryService::class);

        $this->admin = User::factory()->admin()->create();

        $this->residential = $this->createClassification([
            'code' => 'RES',
            'name' => 'Residential',
        ]);

        $this->commercial = $this->createClassification([
            'code' => 'COM',
            'name' => 'Commercial',
        ]);

        $this->createConcessionaire('MTR-001');
        $this->createConcessionaire('MTR-002');
    }

    private function createClassification(
        array $attributes = []
    ): ConcessionaireClassification {
        return ConcessionaireClassification::create(array_merge([
            'code' => 'CLS'.uniqid(),
            'name' => 'Classification '.uniqid(),
            'description' => 'Test classification.',
            'status' => 'ACTIVE',
            'created_by' => $this->admin->id,
        ], $attributes));
    }

    private function createConcessionaire(
        string $meterNumber,
        ?ConcessionaireClassification $classification = null
    ): Concessionaire {
        $connection = ServiceConnection::create([
            'connection_number' => 'SC-'.$meterNumber,
            'service_address' => 'Test Address',
            'barangay' => 'Test Barangay',
            'connection_date' => '2026-01-01',
            'status' => ConnectionStatus::ACTIVE,
            'registered_by' => $this->admin->id,
            'current_ownership_version' => 1,
        ]);

        return Concessionaire::create([
            'meter_number' => $meterNumber,
            'service_connection_id' => $connection->id,
            'classification_id' => (
                $classification ?? $this->residential
            )->id,
            'first_name' => 'Test',
            'last_name' => 'Concessionaire',
            'installation_date' => '2026-01-01',
            'initial_reading' => 0,
            'status' => MeterStatus::ACTIVE,
            'registered_by' => $this->admin->id,
            'registered_at' => now(),
        ]);
    }

    private function historyData(
        array $overrides = [],
        string $meterNumber = 'MTR-001'
    ): array {
        return array_merge([
            'meter_number' => $meterNumber,
            'previous_classification_id' => $this->residential->id,
            'new_classification_id' => $this->commercial->id,
            'effective_period' => '2026-02-01',
            'reason' => 'Approved classification change.',
            'authorized_by' => $this->admin->id,
        ], $overrides);
    }

    public function test_it_records_an_initial_classification(): void
    {
        $history = $this->historyService->recordChange(
            $this->historyData([
                'previous_classification_id' => null,
                'new_classification_id' => $this->residential->id,
                'effective_period' => '2026-01-01',
                'reason' => 'Initial classification.',
            ])
        );

        $this->assertInstanceOf(ClassificationHistory::class, $history);

        $this->assertDatabaseHas('classification_histories', [
            'id' => $history->id,
            'meter_number' => 'MTR-001',
            'previous_classification_id' => null,
            'new_classification_id' => $this->residential->id,
            'authorized_by' => $this->admin->id,
        ]);
    }

    public function test_it_records_a_classification_change(): void
    {
        $history = $this->historyService->recordChange(
            $this->historyData()
        );

        $this->assertDatabaseHas('classification_histories', [
            'id' => $history->id,
            'meter_number' => 'MTR-001',
            'previous_classification_id' => $this->residential->id,
            'new_classification_id' => $this->commercial->id,
        ]);

        $this->assertEquals(
            '2026-02-01',
            $history->effective_period->format('Y-m-d')
        );
    }

    public function test_it_rejects_identical_previous_and_new_classifications(): void
    {
        $this->expectException(ValidationException::class);

        $this->historyService->recordChange(
            $this->historyData([
                'new_classification_id' => $this->residential->id,
            ])
        );
    }

    public function test_it_rejects_effective_period_not_starting_on_first_day(): void
    {
        $this->expectException(ValidationException::class);

        $this->historyService->recordChange(
            $this->historyData([
                'effective_period' => '2026-02-15',
            ])
        );
    }

    public function test_it_rejects_nonexistent_classification(): void
    {
        $this->expectException(ValidationException::class);

        $this->historyService->recordChange(
            $this->historyData([
                'new_classification_id' => 999999,
            ])
        );
    }

    public function test_it_retrieves_history_for_a_meter(): void
    {
        $this->historyService->recordChange(
            $this->historyData([
                'effective_period' => '2026-02-01',
            ])
        );

        $this->historyService->recordChange(
            $this->historyData([
                'effective_period' => '2026-03-01',
                'reason' => 'Another approved change.',
            ])
        );

        $this->historyService->recordChange(
            $this->historyData([
                'effective_period' => '2026-04-01',
            ], 'MTR-002')
        );

        $history = $this->historyService
            ->getHistoryForMeter('MTR-001')
            ->get();

        $this->assertCount(2, $history);

        $this->assertEquals(
            '2026-03-01',
            $history->first()->effective_period->format('Y-m-d')
        );
    }

    public function test_it_searches_history_by_meter_number(): void
    {
        $this->historyService->recordChange(
            $this->historyData()
        );

        $this->historyService->recordChange(
            $this->historyData([
                'effective_period' => '2026-03-01',
            ], 'MTR-002')
        );

        $results = $this->historyService->searchHistory([
            'meter_number' => 'MTR-001',
        ]);

        $this->assertEquals(1, $results->total());

        $this->assertEquals(
            'MTR-001',
            $results->items()[0]->meter_number
        );
    }

    public function test_it_filters_history_by_classification(): void
    {
        $this->historyService->recordChange(
            $this->historyData()
        );

        $results = $this->historyService->searchHistory([
            'classification_id' => $this->commercial->id,
        ]);

        $this->assertEquals(1, $results->total());
    }

    public function test_it_filters_history_by_effective_date_range(): void
    {
        $this->historyService->recordChange(
            $this->historyData([
                'effective_period' => '2026-02-01',
            ])
        );

        $this->historyService->recordChange(
            $this->historyData([
                'effective_period' => '2026-04-01',
                'reason' => 'Another approved change.',
            ])
        );

        $results = $this->historyService->searchHistory([
            'date_from' => '2026-03-01',
            'date_to' => '2026-04-30',
        ]);

        $this->assertEquals(1, $results->total());
    }

    public function test_it_paginates_history_results(): void
    {
        foreach (range(2, 6) as $month) {
            $this->historyService->recordChange(
                $this->historyData([
                    'effective_period' => sprintf(
                        '2026-%02d-01',
                        $month
                    ),
                    'reason' => 'Monthly classification record.',
                ])
            );
        }

        $results = $this->historyService->searchHistory([], 2);

        $this->assertEquals(2, $results->perPage());
        $this->assertEquals(5, $results->total());
        $this->assertEquals(2, $results->count());
    }

    public function test_it_rejects_invalid_date_range(): void
    {
        $this->expectException(ValidationException::class);

        $this->historyService->searchHistory([
            'date_from' => '2026-04-01',
            'date_to' => '2026-02-01',
        ]);
    }

    public function test_it_limits_pagination_page_size(): void
    {
        $results = $this->historyService->searchHistory([], 500);

        $this->assertEquals(100, $results->perPage());
    }
}
