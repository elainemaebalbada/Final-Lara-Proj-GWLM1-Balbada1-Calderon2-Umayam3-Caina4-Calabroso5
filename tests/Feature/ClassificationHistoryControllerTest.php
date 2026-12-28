<?php

namespace Tests\Feature;

use App\Enums\ConnectionStatus;
use App\Enums\MeterStatus;
use App\Models\Concessionaire;
use App\Models\ConcessionaireClassification;
use App\Models\ServiceConnection;
use App\Models\User;
use App\Services\ClassificationHistoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClassificationHistoryControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private ConcessionaireClassification $residential;

    private ConcessionaireClassification $commercial;

    private ClassificationHistoryService $historyService;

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
        string $meterNumber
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
            'classification_id' => $this->residential->id,
            'first_name' => 'Test',
            'last_name' => 'Concessionaire',
            'installation_date' => '2026-01-01',
            'initial_reading' => 0,
            'status' => MeterStatus::ACTIVE,
            'registered_by' => $this->admin->id,
            'registered_at' => now(),
        ]);
    }

    private function recordHistory(
        string $meterNumber = 'MTR-001',
        array $overrides = []
    ): void {
        $this->historyService->recordChange(array_merge([
            'meter_number' => $meterNumber,
            'previous_classification_id' => $this->residential->id,
            'new_classification_id' => $this->commercial->id,
            'effective_period' => '2026-02-01',
            'reason' => 'Approved classification change.',
            'authorized_by' => $this->admin->id,
        ], $overrides));
    }

    public function test_admin_can_view_classification_history(): void
    {
        $this->recordHistory();

        $this->actingAs($this->admin)
            ->get(route('classifications.history'))
            ->assertOk()
            ->assertViewIs('classifications.history')
            ->assertViewHas('history', fn ($records) => $records->total() === 1
            )
            ->assertSee('MTR-001')
            ->assertSee('Residential')
            ->assertSee('Commercial')
            ->assertSee('Approved classification change.');
    }

    public function test_staff_cannot_view_classification_history(): void
    {
        $staff = User::factory()->collector()->create();

        $this->actingAs($staff)
            ->get(route('classifications.history'))
            ->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('classifications.history'))
            ->assertRedirect(route('login'));
    }

    public function test_admin_can_search_history_by_meter_number(): void
    {
        $this->recordHistory('MTR-001');

        $this->recordHistory(
            'MTR-002',
            ['effective_period' => '2026-03-01']
        );

        $this->actingAs($this->admin)
            ->get(route('classifications.history', [
                'meter_number' => 'MTR-001',
            ]))
            ->assertOk()
            ->assertSee('MTR-001')
            ->assertDontSee('MTR-002');
    }

    public function test_admin_can_filter_history_by_classification(): void
    {
        $this->recordHistory();

        $this->recordHistory(
            'MTR-002',
            [
                'previous_classification_id' => null,
                'new_classification_id' => $this->residential->id,
                'effective_period' => '2026-03-01',
                'reason' => 'Initial residential assignment.',
            ]
        );

        $this->actingAs($this->admin)
            ->get(route('classifications.history', [
                'classification_id' => $this->commercial->id,
            ]))
            ->assertOk()
            ->assertViewHas('history', fn ($records) => $records->total() === 1
            );
    }

    public function test_admin_can_filter_history_by_effective_date(): void
    {
        $this->recordHistory(
            'MTR-001',
            ['effective_period' => '2026-02-01']
        );

        $this->recordHistory(
            'MTR-002',
            ['effective_period' => '2026-04-01']
        );

        $this->actingAs($this->admin)
            ->get(route('classifications.history', [
                'date_from' => '2026-03-01',
                'date_to' => '2026-04-30',
            ]))
            ->assertOk()
            ->assertViewHas('history', fn ($records) => $records->total() === 1
            )
            ->assertSee('MTR-002');
    }

    public function test_empty_history_displays_empty_state(): void
    {
        $this->actingAs($this->admin)
            ->get(route('classifications.history'))
            ->assertOk()
            ->assertSee('No classification history found');
    }

    public function test_history_pagination_works(): void
    {
        foreach (range(1, 11) as $number) {
            $year = 2026 + intdiv($number - 1, 12);
            $month = (($number - 1) % 12) + 1;

            $this->recordHistory(
                'MTR-001',
                [
                    'effective_period' => sprintf(
                        '%04d-%02d-01',
                        $year,
                        $month
                    ),
                    'reason' => 'History record '.$number,
                ]
            );
        }

        $this->actingAs($this->admin)
            ->get(route('classifications.history'))
            ->assertOk()
            ->assertViewHas('history', fn ($records) => $records->total() === 11
                && $records->count() === 10
            );
    }

    public function test_history_displays_authorizer_name(): void
    {
        $this->recordHistory();

        $this->actingAs($this->admin)
            ->get(route('classifications.history'))
            ->assertOk()
            ->assertSee($this->admin->name);
    }

    public function test_history_displays_initial_assignment(): void
    {
        $this->recordHistory(
            overrides: [
                'previous_classification_id' => null,
                'new_classification_id' => $this->residential->id,
                'effective_period' => '2026-01-01',
                'reason' => 'Initial classification.',
            ]
        );

        $this->actingAs($this->admin)
            ->get(route('classifications.history'))
            ->assertOk()
            ->assertSee('Initial Assignment');
    }
}
