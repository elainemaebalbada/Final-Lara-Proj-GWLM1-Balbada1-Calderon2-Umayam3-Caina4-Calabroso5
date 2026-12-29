<?php

namespace Tests\Feature;

use App\Enums\ConnectionStatus;
use App\Enums\MeterStatus;
use App\Enums\ReadingStatus;
use App\Enums\ReadingType;
use App\Models\Concessionaire;
use App\Models\ConcessionaireClassification;
use App\Models\ConnectionStatusHistory;
use App\Models\MeterReading;
use App\Models\ServiceConnection;
use App\Models\User;
use App\Services\MeterReadingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MeterReadingTest extends TestCase
{
    use RefreshDatabase;

    private MeterReadingService $readingService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->readingService = app(MeterReadingService::class);
    }

    // ==========================================
    // TEST DATA HELPERS
    // ==========================================

    private function createAdmin(): User
    {
        return User::factory()->admin()->create();
    }

    private function createStaff(): User
    {
        return User::factory()->meterReader()->create();
    }

    /**
     * Create all dependencies required by a meter reading.
     */
    private function createDependencies(
        array $overrides = []
    ): array {
        $admin = $this->createAdmin();

        $classification = ConcessionaireClassification::create([
            'code' => 'RES',
            'name' => 'Residential',
            'status' => 'ACTIVE',
            'created_by' => $admin->id,
        ]);

        $connection = ServiceConnection::create([
            'connection_number' => 'SC-READING-0001',
            'service_address' => '123 Sample Street',
            'barangay' => 'Doongan',
            'connection_date' => now()->subDays(10)->toDateString(),
            'status' => ConnectionStatus::ACTIVE,
            'registered_by' => $admin->id,
            'current_ownership_version' => 1,
        ]);

        $meter = Concessionaire::create(array_merge([
            'meter_number' => '0000123456',
            'service_connection_id' => $connection->id,
            'classification_id' => $classification->id,
            'first_name' => 'Juan',
            'middle_name' => 'Santos',
            'last_name' => 'Dela Cruz',
            'establishment_name' => null,
            'contact_number' => '09123456789',
            'installation_date' => now()->subDays(10)->toDateString(),
            'initial_reading' => '100.000',
            'status' => MeterStatus::ACTIVE,
            'registered_by' => $admin->id,
        ], $overrides));

        return [$admin, $connection, $meter];
    }

    /**
     * Valid regular reading input.
     */
    private function validReadingData(
        Concessionaire $meter,
        array $overrides = []
    ): array {
        return array_merge([
            'meter_number' => $meter->meter_number,
            'billing_period' => now()->startOfMonth()->toDateString(),
            'reading_date' => now()->subDay()->toDateString(),
            'current_reading' => '125.000',
            'remarks' => 'Regular monthly meter reading.',
        ], $overrides);
    }

    /**
     * Create an existing disconnection final reading.
     */
    private function createDisconnectionFinal(
        Concessionaire $meter,
        User $admin,
        string $currentReading = '150.000'
    ): MeterReading {
        $reading = MeterReading::create([
            'meter_number' => $meter->meter_number,
            'billing_period' => null,
            'reading_type' => ReadingType::DISCONNECTION_FINAL,
            'previous_reading_id' => null,
            'previous_reading' => '100.000',
            'current_reading' => $currentReading,
            'consumption' => '50.000',
            'reading_date' => now()->subDays(2)->toDateString(),
            'status' => ReadingStatus::SUBMITTED,
            'is_abnormal' => false,
            'remarks' => 'Final reading before disconnection.',
            'recorded_by' => $admin->id,
            'verified_by' => $admin->id,
            'verified_at' => now(),
        ]);
        ConnectionStatusHistory::create([
            'service_connection_id' => $meter->service_connection_id,
            'meter_number' => $meter->meter_number,
            'final_reading_id' => $reading->id,
            'previous_status' => 'ACTIVE',
            'new_status' => 'DISCONNECTED',
            'effective_at' => now()->subDays(2),
            'reason' => 'Disconnection evidence.',
            'authorized_by' => $admin->id,
        ]);

        return $reading;
    }

    // ==========================================
    // INITIAL BASELINE TESTS
    // ==========================================

    public function test_initial_baseline_can_be_created(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $reading = $this->readingService->createBaseline(
            ReadingType::INITIAL,
            [
                'meter_number' => $meter->meter_number,
                'reading_date' => now()->subDay()->toDateString(),
            ],
            $admin
        );

        $this->assertDatabaseHas('meter_readings', [
            'id' => $reading->id,
            'meter_number' => $meter->meter_number,
            'reading_type' => 'INITIAL',
            'current_reading' => '100.000',
            'status' => 'SUBMITTED',
        ]);

        $this->assertNull($reading->previous_reading_id);
        $this->assertNull($reading->consumption);
    }

    public function test_initial_baseline_uses_registered_initial_reading(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies([
                'initial_reading' => '250.500',
            ]);

        $reading = $this->readingService->createBaseline(
            ReadingType::INITIAL,
            [
                'meter_number' => $meter->meter_number,
                'reading_date' => now()->subDay()->toDateString(),
            ],
            $admin
        );

        $this->assertEquals(
            '250.500',
            $reading->current_reading
        );
    }

    public function test_initial_baseline_cannot_be_created_twice(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $data = [
            'meter_number' => $meter->meter_number,
            'reading_date' => now()->subDay()->toDateString(),
        ];

        $this->readingService->createBaseline(
            ReadingType::INITIAL,
            $data,
            $admin
        );

        $this->expectException(ValidationException::class);

        $this->readingService->createBaseline(
            ReadingType::INITIAL,
            $data,
            $admin
        );
    }

    public function test_baseline_rejects_future_reading_date(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $this->expectException(ValidationException::class);

        $this->readingService->createBaseline(
            ReadingType::INITIAL,
            [
                'meter_number' => $meter->meter_number,
                'reading_date' => now('Asia/Manila')->addDay()->toDateString(),
            ],
            $admin
        );
    }

    public function test_baseline_rejects_inactive_meter(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies([
                'status' => MeterStatus::INACTIVE,
            ]);

        $this->expectException(ValidationException::class);

        $this->readingService->createBaseline(
            ReadingType::INITIAL,
            [
                'meter_number' => $meter->meter_number,
                'reading_date' => now()->subDay()->toDateString(),
            ],
            $admin
        );
    }

    // ==========================================
    // REGULAR READING CREATION TESTS
    // ==========================================

    public function test_regular_reading_draft_can_be_created(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $staff = $this->createStaff();

        $reading = $this->readingService->createDraft(
            $this->validReadingData($meter),
            $staff
        );

        $this->assertDatabaseHas('meter_readings', [
            'id' => $reading->id,
            'meter_number' => $meter->meter_number,
            'reading_type' => 'REGULAR',
            'status' => 'DRAFT',
            'recorded_by' => $staff->id,
        ]);
    }

    public function test_consumption_is_calculated_automatically(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $staff = $this->createStaff();

        $reading = $this->readingService->createDraft(
            $this->validReadingData($meter, [
                'current_reading' => '125.500',
            ]),
            $staff
        );

        $this->assertEquals(
            '100.000',
            $reading->previous_reading
        );

        $this->assertEquals(
            '125.500',
            $reading->current_reading
        );

        $this->assertEquals(
            '25.500',
            $reading->consumption
        );
    }

    public function test_regular_reading_references_previous_reading(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $this->readingService->createBaseline(
            ReadingType::INITIAL,
            [
                'meter_number' => $meter->meter_number,
                'reading_date' => now()->subDays(3)->toDateString(),
            ],
            $admin
        );

        $staff = $this->createStaff();

        $reading = $this->readingService->createDraft(
            $this->validReadingData($meter),
            $staff
        );

        $this->assertNotNull($reading->previous_reading_id);

        $this->assertDatabaseHas('meter_readings', [
            'id' => $reading->previous_reading_id,
            'reading_type' => 'INITIAL',
        ]);
    }

    public function test_regular_reading_preserves_meter_number_leading_zeros(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $reading = $this->readingService->createDraft(
            $this->validReadingData($meter),
            $this->createStaff()
        );

        $this->assertEquals(
            '0000123456',
            $reading->meter_number
        );
    }

    public function test_negative_reading_is_rejected(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $this->expectException(ValidationException::class);

        $this->readingService->createDraft(
            $this->validReadingData($meter, [
                'current_reading' => '-10.000',
            ]),
            $this->createStaff()
        );
    }

    public function test_reading_with_more_than_three_decimal_places_is_rejected(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $this->expectException(ValidationException::class);

        $this->readingService->createDraft(
            $this->validReadingData($meter, [
                'current_reading' => '125.1234',
            ]),
            $this->createStaff()
        );
    }

    public function test_current_reading_cannot_be_lower_than_previous_reading(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $this->expectException(ValidationException::class);

        $this->readingService->createDraft(
            $this->validReadingData($meter, [
                'current_reading' => '90.000',
            ]),
            $this->createStaff()
        );
    }

    public function test_existing_reading_respects_role_permissions(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $reader = $this->createStaff();

        $reading = $this->readingService->createDraft(
            $this->validReadingData($meter),
            $reader
        );

        $details = route('meter-readings.show', $reading);
        $submit = route('meter-readings.submit', $reading);

        $this->actingAs(User::factory()->collector()->create());

        $this->get($details)->assertForbidden();
        $this->patch($submit)->assertForbidden();

        $this->actingAs(User::factory()->treasurer()->create());

        $this->get($details)
            ->assertOk()
            ->assertDontSee($submit, false);

        $this->patch($submit)->assertForbidden();

        $this->assertSame(
            'DRAFT',
            $reading->fresh()->status->value
        );

        $this->actingAs($reader);

        $this->get($details)
            ->assertOk()
            ->assertSee($submit, false);

        $this->patch($submit)->assertRedirect($details);

        $this->assertSame(
            'SUBMITTED',
            $reading->fresh()->status->value
        );
    }

    public function test_future_reading_date_is_rejected(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $this->expectException(ValidationException::class);

        $this->readingService->createDraft(
            $this->validReadingData($meter, [
                'reading_date' => now('Asia/Manila')->addDay()->toDateString(),
            ]),
            $this->createStaff()
        );
    }

    public function test_billing_period_follows_manila_new_month(): void
    {
        $this->travelTo(
            \Illuminate\Support\Carbon::parse(
                '2026-12-31 15:59:59',
                'UTC'
            )
        );

        [$admin, $connection, $meter] =
            $this->createDependencies();

        $data = $this->validReadingData($meter, [
            'billing_period' => '2027-01-01',
            'reading_date' => '2027-01-01',
        ]);

        try {
            $this->readingService->createDraft(
                $data,
                $admin
            );

            $this->fail(
                'A future Manila billing period must be rejected.'
            );
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'billing_period',
                $exception->errors()
            );
        }

        $this->travelTo(
            \Illuminate\Support\Carbon::parse(
                '2026-12-31 16:00:00',
                'UTC'
            )
        );

        $reading = $this->readingService->createDraft(
            $data,
            $admin
        );

        $this->assertSame(
            '2027-01-01',
            $reading->billing_period->toDateString()
        );

        $this->assertSame(
            '2027-01-01',
            $reading->reading_date->toDateString()
        );
    }

    public function test_future_billing_period_is_rejected(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $this->expectException(ValidationException::class);

        $this->readingService->createDraft(
            $this->validReadingData($meter, [
                'billing_period' => now('Asia/Manila')->startOfMonth()->addMonth()->toDateString(),
            ]),
            $this->createStaff()
        );
    }

    public function test_billing_period_must_be_first_day_of_month(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $this->expectException(ValidationException::class);

        $this->readingService->createDraft(
            $this->validReadingData($meter, [
                'billing_period' => now()->format('Y-m-15'),
            ]),
            $this->createStaff()
        );
    }

    public function test_duplicate_regular_reading_is_rejected(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $staff = $this->createStaff();

        $data = $this->validReadingData($meter);

        $this->readingService->createDraft($data, $staff);

        $this->expectException(ValidationException::class);

        $this->readingService->createDraft($data, $staff);
    }

    public function test_regular_reading_requires_active_meter(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies([
                'status' => MeterStatus::INACTIVE,
            ]);

        $this->expectException(ValidationException::class);

        $this->readingService->createDraft(
            $this->validReadingData($meter),
            $this->createStaff()
        );
    }

    public function test_regular_reading_requires_active_service_connection(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $connection->status = ConnectionStatus::INACTIVE;
        $connection->save();

        $this->expectException(ValidationException::class);

        $this->readingService->createDraft(
            $this->validReadingData($meter),
            $this->createStaff()
        );
    }

    public function test_reading_date_cannot_precede_meter_installation(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $this->expectException(ValidationException::class);

        $this->readingService->createDraft(
            $this->validReadingData($meter, [
                'reading_date' => now()
                    ->subDays(15)
                    ->toDateString(),
            ]),
            $this->createStaff()
        );
    }

    // ==========================================
    // READING SEQUENCE TESTS
    // ==========================================

    public function test_earlier_billing_period_cannot_be_inserted_after_later_period(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $staff = $this->createStaff();

        $this->readingService->createDraft(
            $this->validReadingData($meter, [
                'billing_period' => now()
                    ->startOfMonth()
                    ->toDateString(),
            ]),
            $staff
        );

        $this->expectException(ValidationException::class);

        $this->readingService->createDraft(
            $this->validReadingData($meter, [
                'billing_period' => now()
                    ->subMonth()
                    ->startOfMonth()
                    ->toDateString(),
                'reading_date' => now()
                    ->subMonth()
                    ->subDay()
                    ->toDateString(),
            ]),
            $staff
        );
    }


    public function test_unresolved_earlier_draft_blocks_subsequent_reading(): void
    {
        // Install the meter early enough to support
        // both the previous and current billing periods.
        [$admin, $connection, $meter] =
            $this->createDependencies([
                'installation_date' => now()
                    ->subMonths(3)
                    ->toDateString(),
            ]);

        $staff = $this->createStaff();

        $earlierPeriod = now()
            ->subMonth()
            ->startOfMonth()
            ->toDateString();

        // Create an unresolved earlier draft.
        $this->readingService->createDraft(
            $this->validReadingData($meter, [
                'billing_period' => $earlierPeriod,
                'reading_date' => now()
                    ->subMonth()
                    ->subDay()
                    ->toDateString(),
            ]),
            $staff
        );

        // A subsequent reading must be rejected
        // while the earlier draft remains unresolved.
        $this->expectException(ValidationException::class);

        $this->readingService->createDraft(
            $this->validReadingData($meter),
            $staff
        );
    }


    // ==========================================
    // SUBMISSION TESTS
    // ==========================================

    public function test_normal_draft_can_be_submitted(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $staff = $this->createStaff();

        $reading = $this->readingService->createDraft(
            $this->validReadingData($meter),
            $staff
        );

        $submitted = $this->readingService->submit(
            $reading,
            $staff
        );

        $this->assertEquals(
            ReadingStatus::SUBMITTED,
            $submitted->status
        );
    }

    public function test_only_draft_readings_can_be_submitted(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $staff = $this->createStaff();

        $reading = $this->readingService->createDraft(
            $this->validReadingData($meter),
            $staff
        );

        $this->readingService->submit($reading, $staff);

        $this->expectException(ValidationException::class);

        $this->readingService->submit($reading, $staff);
    }

    // ==========================================
    // ABNORMAL CONSUMPTION TESTS
    // ==========================================

    public function test_abnormal_consumption_is_detected(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $staff = $this->createStaff();

        /*
         * Create three historical regular readings.
         * Each historical consumption is 10 units.
         */

        $periods = [
            now()->subMonths(3)->startOfMonth(),
            now()->subMonths(2)->startOfMonth(),
            now()->subMonth()->startOfMonth(),
        ];

        $currentValues = [
            '80.000',
            '90.000',
            '100.000',
        ];

        $previousValues = [
            '70.000',
            '80.000',
            '90.000',
        ];

        foreach ($periods as $index => $period) {
            MeterReading::create([
                'meter_number' => $meter->meter_number,
                'billing_period' => $period->toDateString(),
                'reading_type' => ReadingType::REGULAR,
                'previous_reading_id' => null,
                'previous_reading' => $previousValues[$index],
                'current_reading' => $currentValues[$index],
                'consumption' => '10.000',
                'reading_date' => $period
                    ->copy()
                    ->endOfMonth()
                    ->toDateString(),
                'status' => ReadingStatus::SUBMITTED,
                'is_abnormal' => false,
                'recorded_by' => $staff->id,
            ]);
        }

        /*
         * Previous reading = 100.
         * Current reading = 130.
         * Consumption = 30.
         *
         * Three-period average = 10.
         * 30 exceeds twice the average.
         */

        $reading = $this->readingService->createDraft(
            $this->validReadingData($meter, [
                'current_reading' => '130.000',
            ]),
            $staff
        );

        $this->assertTrue($reading->is_abnormal);

        $this->assertEquals(
            '30.000',
            $reading->consumption
        );
    }

    public function test_normal_consumption_is_not_flagged(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $staff = $this->createStaff();

        $reading = $this->readingService->createDraft(
            $this->validReadingData($meter, [
                'current_reading' => '110.000',
            ]),
            $staff
        );

        $this->assertFalse($reading->is_abnormal);
    }

    public function test_abnormal_reading_is_flagged_when_submitted(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $staff = $this->createStaff();

        $periods = [
            now()->subMonths(3)->startOfMonth(),
            now()->subMonths(2)->startOfMonth(),
            now()->subMonth()->startOfMonth(),
        ];

        foreach ($periods as $index => $period) {
            MeterReading::create([
                'meter_number' => $meter->meter_number,
                'billing_period' => $period->toDateString(),
                'reading_type' => ReadingType::REGULAR,
                'previous_reading' => '90.000',
                'current_reading' => '100.000',
                'consumption' => '10.000',
                'reading_date' => $period
                    ->copy()
                    ->endOfMonth()
                    ->toDateString(),
                'status' => ReadingStatus::SUBMITTED,
                'is_abnormal' => false,
                'recorded_by' => $staff->id,
            ]);
        }

        $reading = $this->readingService->createDraft(
            $this->validReadingData($meter, [
                'current_reading' => '130.000',
            ]),
            $staff
        );

        $submitted = $this->readingService->submit(
            $reading,
            $staff
        );

        $this->assertEquals(
            ReadingStatus::FLAGGED,
            $submitted->status
        );

        $this->assertTrue($submitted->is_abnormal);
    }

    public function test_administrator_can_clear_abnormal_flag(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $staff = $this->createStaff();

        $reading = MeterReading::create([
            'meter_number' => $meter->meter_number,
            'billing_period' => now()->startOfMonth()->toDateString(),
            'reading_type' => ReadingType::REGULAR,
            'previous_reading' => '100.000',
            'current_reading' => '150.000',
            'consumption' => '50.000',
            'reading_date' => now()->subDay()->toDateString(),
            'status' => ReadingStatus::FLAGGED,
            'is_abnormal' => true,
            'recorded_by' => $staff->id,
        ]);

        $cleared = $this->readingService->clearFlag(
            $reading,
            $admin,
            'Verified abnormal meter movement.'
        );

        $this->assertEquals(
            ReadingStatus::SUBMITTED,
            $cleared->status
        );

        $this->assertFalse($cleared->is_abnormal);

        $this->assertEquals(
            $admin->id,
            $cleared->verified_by
        );

        $this->assertNotNull($cleared->verified_at);
    }

    public function test_staff_cannot_clear_abnormal_flag(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $staff = $this->createStaff();

        $reading = MeterReading::create([
            'meter_number' => $meter->meter_number,
            'billing_period' => now()->startOfMonth()->toDateString(),
            'reading_type' => ReadingType::REGULAR,
            'previous_reading' => '100.000',
            'current_reading' => '150.000',
            'consumption' => '50.000',
            'reading_date' => now()->subDay()->toDateString(),
            'status' => ReadingStatus::FLAGGED,
            'is_abnormal' => true,
            'recorded_by' => $staff->id,
        ]);

        $this->expectException(
            \Symfony\Component\HttpKernel\Exception\HttpException::class
        );

        $this->readingService->clearFlag(
            $reading,
            $staff,
            'Attempted unauthorized clearance.'
        );
    }

    // ==========================================
    // RECONNECTION TESTS
    // ==========================================

    public function test_valid_reconnection_activates_meter_and_connection(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $connection->status = ConnectionStatus::DISCONNECTED;
        $connection->save();

        $meter->status = MeterStatus::DISCONNECTED;
        $meter->save();

        $this->createDisconnectionFinal(
            $meter,
            $admin
        );

        $reading = $this->readingService->reconnect(
            [
                'meter_number' => $meter->meter_number,
                'reading_date' => now()->subDay()->toDateString(),
                'current_reading' => '150.000',
            ],
            $admin,
            'Approved service reconnection.'
        );

        $this->assertEquals(
            ReadingStatus::SUBMITTED,
            $reading->status
        );

        $this->assertEquals(
            MeterStatus::ACTIVE,
            $meter->fresh()->status
        );

        $this->assertEquals(
            ConnectionStatus::ACTIVE,
            $connection->fresh()->status
        );

        $this->assertDatabaseHas(
            'connection_status_histories',
            [
                'service_connection_id' => $connection->id,
                'previous_status' => 'DISCONNECTED',
                'new_status' => 'ACTIVE',
                'baseline_reading_id' => $reading->id,
                'authorized_by' => $admin->id,
            ]
        );
    }

    public function test_unexpected_reconnection_movement_is_flagged(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $connection->status = ConnectionStatus::DISCONNECTED;
        $connection->save();

        $meter->status = MeterStatus::DISCONNECTED;
        $meter->save();

        $this->createDisconnectionFinal(
            $meter,
            $admin
        );

        $reading = $this->readingService->reconnect(
            [
                'meter_number' => $meter->meter_number,
                'reading_date' => now()->subDay()->toDateString(),
                'current_reading' => '155.000',
            ],
            $admin,
            'Unexpected meter movement review.'
        );

        $this->assertEquals(
            ReadingStatus::FLAGGED,
            $reading->status
        );

        $this->assertTrue($reading->is_abnormal);

        $this->assertEquals(
            MeterStatus::DISCONNECTED,
            $meter->fresh()->status
        );

        $this->assertEquals(
            ConnectionStatus::DISCONNECTED,
            $connection->fresh()->status
        );
    }

    public function test_reconnection_requires_disconnection_final_reading(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $connection->status = ConnectionStatus::DISCONNECTED;
        $connection->save();

        $meter->status = MeterStatus::DISCONNECTED;
        $meter->save();

        $this->expectException(ValidationException::class);

        $this->readingService->reconnect(
            [
                'meter_number' => $meter->meter_number,
                'reading_date' => now()->subDay()->toDateString(),
                'current_reading' => '150.000',
            ],
            $admin,
            'Approved service reconnection.'
        );
    }

    public function test_staff_cannot_reconnect_meter(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $connection->status = ConnectionStatus::DISCONNECTED;
        $connection->save();

        $meter->status = MeterStatus::DISCONNECTED;
        $meter->save();

        $staff = $this->createStaff();

        $this->expectException(
            \Symfony\Component\HttpKernel\Exception\HttpException::class
        );

        $this->readingService->reconnect(
            [
                'meter_number' => $meter->meter_number,
                'reading_date' => now()->subDay()->toDateString(),
                'current_reading' => '150.000',
            ],
            $staff,
            'Unauthorized reconnection attempt.'
        );
    }

    public function test_flagged_reconnection_can_be_completed_after_review(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $connection->status = ConnectionStatus::DISCONNECTED;
        $connection->save();

        $meter->status = MeterStatus::DISCONNECTED;
        $meter->save();

        $this->createDisconnectionFinal(
            $meter,
            $admin
        );

        $reading = $this->readingService->reconnect(
            [
                'meter_number' => $meter->meter_number,
                'reading_date' => now()->subDay()->toDateString(),
                'current_reading' => '155.000',
            ],
            $admin,
            'Unexpected movement requires review.'
        );

        $this->readingService->clearFlag(
            $reading,
            $admin,
            'Reviewed and approved meter movement.'
        );

        $completed = $this->readingService->completeReconnection(
            $reading,
            $admin,
            'Reconnection approved after investigation.'
        );

        $this->assertEquals(
            ReadingStatus::SUBMITTED,
            $completed->status
        );

        $this->assertEquals(
            MeterStatus::ACTIVE,
            $meter->fresh()->status
        );

        $this->assertEquals(
            ConnectionStatus::ACTIVE,
            $connection->fresh()->status
        );
    }

    public function test_unlinked_disconnection_final_cannot_authorize_reconnection(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();
        $connection->update(['status' => ConnectionStatus::DISCONNECTED]);
        $meter->update(['status' => MeterStatus::DISCONNECTED]);
        $this->createDisconnectionFinal($meter, $admin);
        ConnectionStatusHistory::query()->update(['final_reading_id' => null]);

        $this->expectException(ValidationException::class);
        $this->readingService->reconnect([
            'meter_number' => $meter->meter_number,
            'reading_date' => now()->subDay()->toDateString(),
            'current_reading' => '150.000',
        ], $admin, 'Attempt without linked evidence.');
    }

    public function test_reconnection_requires_later_observation_date(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();
        $connection->update(['status' => ConnectionStatus::DISCONNECTED]);
        $meter->update(['status' => MeterStatus::DISCONNECTED]);
        $final = $this->createDisconnectionFinal($meter, $admin);
        $this->expectException(ValidationException::class);
        $this->readingService->reconnect([
            'meter_number' => $meter->meter_number,
            'reading_date' => $final->reading_date->format('Y-m-d'),
            'current_reading' => '150.000',
        ], $admin, 'Ambiguous same-day observation.');
    }

    public function test_pending_reconnection_cannot_be_recorded_twice(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();
        $connection->update(['status' => ConnectionStatus::DISCONNECTED]);
        $meter->update(['status' => MeterStatus::DISCONNECTED]);
        $this->createDisconnectionFinal($meter, $admin);
        $data = [
            'meter_number' => $meter->meter_number,
            'reading_date' => now()->subDay()->toDateString(),
            'current_reading' => '155.000',
        ];
        $this->readingService->reconnect($data, $admin, 'Flag unexpected movement.');
        $this->expectException(ValidationException::class);
        $this->readingService->reconnect($data, $admin, 'Duplicate pending baseline.');
    }

    public function test_reviewed_baseline_cannot_activate_without_current_disconnection_evidence(): void
    {
        [$admin, $connection, $meter] = $this->createDependencies();
        $connection->update(['status' => ConnectionStatus::DISCONNECTED]);
        $meter->update(['status' => MeterStatus::DISCONNECTED]);
        $this->createDisconnectionFinal($meter, $admin);
        $reading = $this->readingService->reconnect([
            'meter_number' => $meter->meter_number,
            'reading_date' => now()->subDay()->toDateString(),
            'current_reading' => '155.000',
        ], $admin, 'Unexpected movement requires review.');
        $this->readingService->clearFlag($reading, $admin, 'Reviewed movement.');
        ConnectionStatusHistory::query()->update(['final_reading_id' => null]);
        try {
            $this->readingService->completeReconnection($reading, $admin, 'Authorize reconnection.');
            $this->fail('Missing current disconnection evidence should block activation.');
        } catch (ValidationException) {
            $this->assertSame(ConnectionStatus::DISCONNECTED, $connection->fresh()->status);
            $this->assertSame(MeterStatus::DISCONNECTED, $meter->fresh()->status);
        }
    }

    // ==========================================
    // AUDIT TESTS
    // ==========================================

    public function test_creating_reading_generates_audit_record(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $staff = $this->createStaff();

        $reading = $this->readingService->createDraft(
            $this->validReadingData($meter),
            $staff,
            '127.0.0.1'
        );

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $staff->id,
            'action' => 'CREATE',
            'entity_type' => 'METER_READING',
            'entity_key' => (string) $reading->id,
        ]);
    }

    public function test_submitting_reading_generates_audit_record(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $staff = $this->createStaff();

        $reading = $this->readingService->createDraft(
            $this->validReadingData($meter),
            $staff
        );

        $this->readingService->submit(
            $reading,
            $staff
        );

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $staff->id,
            'action' => 'SUBMIT',
            'entity_type' => 'METER_READING',
            'entity_key' => (string) $reading->id,
        ]);
    }

    public function test_initial_baseline_generates_audit_record(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $reading = $this->readingService->createBaseline(
            ReadingType::INITIAL,
            [
                'meter_number' => $meter->meter_number,
                'reading_date' => now()->subDay()->toDateString(),
            ],
            $admin
        );

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'CREATE',
            'entity_type' => 'METER_READING',
            'entity_key' => (string) $reading->id,
        ]);
    }

    // ==========================================
    // MODEL RELATIONSHIP TESTS
    // ==========================================

    public function test_reading_belongs_to_concessionaire(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $reading = $this->readingService->createDraft(
            $this->validReadingData($meter),
            $this->createStaff()
        );

        $this->assertInstanceOf(
            Concessionaire::class,
            $reading->concessionaire
        );

        $this->assertEquals(
            $meter->meter_number,
            $reading->concessionaire->meter_number
        );
    }

    public function test_reading_belongs_to_recorded_employee(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $staff = $this->createStaff();

        $reading = $this->readingService->createDraft(
            $this->validReadingData($meter),
            $staff
        );

        $this->assertEquals(
            $staff->id,
            $reading->recordedBy->id
        );
    }

    public function test_reading_is_editable_only_while_draft(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $staff = $this->createStaff();

        $reading = $this->readingService->createDraft(
            $this->validReadingData($meter),
            $staff
        );

        $this->assertTrue($reading->isEditable());

        $submitted = $this->readingService->submit(
            $reading,
            $staff
        );

        $this->assertFalse($submitted->isEditable());
    }

    public function test_initial_reading_is_recognized_as_baseline(): void
    {
        [$admin, $connection, $meter] =
            $this->createDependencies();

        $reading = $this->readingService->createBaseline(
            ReadingType::INITIAL,
            [
                'meter_number' => $meter->meter_number,
                'reading_date' => now()->subDay()->toDateString(),
            ],
            $admin
        );

        $this->assertTrue($reading->isBaseline());
    }
}
