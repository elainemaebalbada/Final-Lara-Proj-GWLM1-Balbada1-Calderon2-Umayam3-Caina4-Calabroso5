<?php

namespace Tests\Feature;

use App\Enums\ConnectionStatus;
use App\Enums\MeterStatus;
use App\Enums\ReadingStatus;
use App\Enums\ReadingType;
use App\Models\Concessionaire;
use App\Models\ConcessionaireClassification;
use App\Models\MeterReading;
use App\Models\MeterReplacement;
use App\Models\ServiceConnection;
use App\Models\User;
use App\Services\MeterReplacementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MeterReplacementTest extends TestCase
{
    use RefreshDatabase;

    private MeterReplacementService $replacementService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->replacementService = app(
            MeterReplacementService::class
        );
    }

    // ==========================================
    // TEST DATA HELPERS
    // ==========================================

    private function createAdmin(): User
    {
        return User::factory()->admin()->create();
    }

    private function createDependencies(): array
    {
        $admin = $this->createAdmin();

        $classification = ConcessionaireClassification::create([
            'code' => 'RES',
            'name' => 'Residential',
            'status' => 'ACTIVE',
            'created_by' => $admin->id,
        ]);

        $connection = ServiceConnection::create([
            'connection_number' => 'SC-REPLACE-0001',
            'service_address' => '123 Sample Street',
            'barangay' => 'Doongan',
            'connection_date' => now()->subMonths(2)->toDateString(),
            'status' => ConnectionStatus::ACTIVE,
            'registered_by' => $admin->id,
            'current_ownership_version' => 1,
        ]);

        $oldMeter = $this->createMeter(
            $admin,
            $connection,
            $classification,
            '0000123456'
        );

        app(\App\Services\ClassificationHistoryService::class)->recordInitialAssignment($oldMeter, $admin);
        // The replacement number must be unused until the lifecycle transaction.
        $newMeter = new Concessionaire([
            ...$oldMeter->only(['service_connection_id', 'classification_id', 'first_name', 'middle_name', 'last_name', 'establishment_name', 'contact_number']),
            'meter_number' => '0000654321',
            'installation_date' => now()->toDateString(),
            'initial_reading' => '0.000',
            'status' => MeterStatus::ACTIVE,
            'registered_by' => $admin->id,
        ]);

        return [
            $admin,
            $connection,
            $classification,
            $oldMeter,
            $newMeter,
        ];
    }

    private function createMeter(
        User $admin,
        ServiceConnection $connection,
        ConcessionaireClassification $classification,
        string $meterNumber,
        array $overrides = []
    ): Concessionaire {
        return Concessionaire::create(array_merge([
            'meter_number' => $meterNumber,
            'service_connection_id' => $connection->id,
            'classification_id' => $classification->id,
            'first_name' => 'Juan',
            'middle_name' => 'Santos',
            'last_name' => 'Dela Cruz',
            'establishment_name' => null,
            'contact_number' => '09123456789',
            'installation_date' => now()->subMonth()->toDateString(),
            'initial_reading' => '100.000',
            'status' => MeterStatus::ACTIVE,
            'registered_by' => $admin->id,
        ], $overrides));
    }

    private function validReplacementData(
        Concessionaire $oldMeter,
        Concessionaire $newMeter,
        array $overrides = []
    ): array {
        return array_merge([
            'old_meter_number' => $oldMeter->meter_number,
            'new_meter_number' => $newMeter->meter_number,
            'replacement_date' => now()->toDateString(),
            'old_final_reading' => '150.000',
            'new_initial_reading' => '0.000',
            'reason' => 'Old meter was damaged.',
        ], $overrides);
    }

    private function assertValidationFailure(
        array $data,
        User $admin,
        string $field
    ): void {
        try {
            $this->replacementService->replace(
                $data,
                $admin
            );

            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                $field,
                $exception->errors()
            );
        }
    }

    // ==========================================
    // SUCCESSFUL REPLACEMENT
    // ==========================================

    public function test_meter_can_be_successfully_replaced(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $replacement = $this->replacementService->replace(
            $this->validReplacementData(
                $oldMeter,
                $newMeter
            ),
            $admin
        );

        $this->assertInstanceOf(
            MeterReplacement::class,
            $replacement
        );

        $this->assertDatabaseHas('meter_replacements', [
            'id' => $replacement->id,
            'old_meter_number' => $oldMeter->meter_number,
            'new_meter_number' => $newMeter->meter_number,
            'old_final_reading' => '150.000',
            'new_initial_reading' => '0.000',
            'recorded_by' => $admin->id,
        ]);
    }

    public function test_successful_replacement_marks_old_meter_as_replaced(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $this->replacementService->replace(
            $this->validReplacementData(
                $oldMeter,
                $newMeter
            ),
            $admin
        );

        $this->assertDatabaseHas('concessionaires', [
            'meter_number' => $oldMeter->meter_number,
            'status' => MeterStatus::REPLACED->value,
        ]);
    }

    public function test_new_meter_remains_active_after_replacement(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $this->replacementService->replace(
            $this->validReplacementData(
                $oldMeter,
                $newMeter
            ),
            $admin
        );

        $this->assertDatabaseHas('concessionaires', [
            'meter_number' => $newMeter->meter_number,
            'status' => MeterStatus::ACTIVE->value,
        ]);
    }

    public function test_replacement_preserves_meter_numbers_with_leading_zeros(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $replacement = $this->replacementService->replace(
            $this->validReplacementData(
                $oldMeter,
                $newMeter
            ),
            $admin
        );

        $this->assertSame(
            '0000123456',
            $replacement->old_meter_number
        );

        $this->assertSame(
            '0000654321',
            $replacement->new_meter_number
        );
    }

    public function test_replacement_records_employee_who_performed_it(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $replacement = $this->replacementService->replace(
            $this->validReplacementData(
                $oldMeter,
                $newMeter
            ),
            $admin
        );

        $this->assertEquals(
            $admin->id,
            $replacement->recordedBy->id
        );
    }

    // ==========================================
    // METER VALIDATION
    // ==========================================

    public function test_nonexistent_old_meter_is_rejected(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $data = $this->validReplacementData(
            $oldMeter,
            $newMeter,
            [
                'old_meter_number' => '9999999999',
            ]
        );

        $this->assertValidationFailure(
            $data,
            $admin,
            'old_meter_number'
        );
    }

    public function test_malformed_new_meter_number_is_rejected(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $data = $this->validReplacementData(
            $oldMeter,
            $newMeter,
            [
                'new_meter_number' => 'BAD-NUMBER',
            ]
        );

        $this->assertValidationFailure(
            $data,
            $admin,
            'new_meter_number'
        );
    }

    public function test_same_meter_cannot_replace_itself(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
        ] = $this->createDependencies();

        $data = [
            'old_meter_number' => $oldMeter->meter_number,
            'new_meter_number' => $oldMeter->meter_number,
            'replacement_date' => now()->toDateString(),
            'old_final_reading' => '150.000',
            'new_initial_reading' => '0.000',
            'reason' => 'Meter replacement.',
        ];

        $this->assertValidationFailure(
            $data,
            $admin,
            'new_meter_number'
        );
    }

    public function test_inactive_old_meter_cannot_be_replaced(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $oldMeter->update([
            'status' => MeterStatus::INACTIVE,
        ]);

        $this->assertValidationFailure(
            $this->validReplacementData(
                $oldMeter,
                $newMeter
            ),
            $admin,
            'old_meter_number'
        );
    }

    public function test_disconnected_old_meter_cannot_be_replaced(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $oldMeter->update([
            'status' => MeterStatus::DISCONNECTED,
        ]);

        $this->assertValidationFailure(
            $this->validReplacementData(
                $oldMeter,
                $newMeter
            ),
            $admin,
            'old_meter_number'
        );
    }

    public function test_replaced_meter_cannot_be_replaced_again(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $oldMeter->update([
            'status' => MeterStatus::REPLACED,
        ]);

        $this->assertValidationFailure(
            $this->validReplacementData(
                $oldMeter,
                $newMeter
            ),
            $admin,
            'old_meter_number'
        );
    }

    public function test_inactive_new_meter_cannot_be_used(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $newMeter->status = MeterStatus::INACTIVE;
        $newMeter->save();

        $this->assertValidationFailure(
            $this->validReplacementData(
                $oldMeter,
                $newMeter
            ),
            $admin,
            'new_meter_number'
        );
    }

    public function test_meters_from_different_connections_are_rejected(): void
    {
        [
            $admin,
            ,
            $classification,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $anotherConnection = ServiceConnection::create([
            'connection_number' => 'SC-REPLACE-0002',
            'service_address' => '456 Another Street',
            'barangay' => 'Pala-o',
            'connection_date' => now()->subMonths(2)->toDateString(),
            'status' => ConnectionStatus::ACTIVE,
            'registered_by' => $admin->id,
            'current_ownership_version' => 1,
        ]);

        $newMeter->service_connection_id = $anotherConnection->id;
        $newMeter->save();

        $this->assertValidationFailure(
            $this->validReplacementData(
                $oldMeter,
                $newMeter
            ),
            $admin,
            'new_meter_number'
        );
    }

    // ==========================================
    // DATE VALIDATION
    // ==========================================

    public function test_existing_replacement_respects_role_permissions(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $replacement = app(
            \App\Services\MeterReplacementService::class
        )->replace(
            $this->validReplacementData($oldMeter, $newMeter),
            $admin
        );

        $details = route(
            'meter-replacements.show',
            $replacement
        );

        $this->actingAs(User::factory()->collector()->create());

        $this->get($details)->assertForbidden();

        $this->actingAs(User::factory()->treasurer()->create());

        $this->get($details)->assertOk();

        $this->actingAs(User::factory()->meterReader()->create());

        $this->get($details)->assertOk();

        $this->actingAs($admin);

        $this->get($details)->assertOk();
    }

    public function test_future_replacement_date_is_rejected(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $data = $this->validReplacementData(
            $oldMeter,
            $newMeter,
            [
                'replacement_date' => now('Asia/Manila')->addDay()->toDateString(),
            ]
        );

        $this->assertValidationFailure(
            $data,
            $admin,
            'replacement_date'
        );
    }

    public function test_invalid_replacement_date_is_rejected(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $data = $this->validReplacementData(
            $oldMeter,
            $newMeter,
            [
                'replacement_date' => '2026-02-30',
            ]
        );

        $this->assertValidationFailure(
            $data,
            $admin,
            'replacement_date'
        );
    }

    public function test_replacement_before_installation_date_is_rejected(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $data = $this->validReplacementData(
            $oldMeter,
            $newMeter,
            [
                'replacement_date' => now()
                    ->subMonths(2)
                    ->toDateString(),
            ]
        );

        $this->assertValidationFailure(
            $data,
            $admin,
            'replacement_date'
        );
    }

    // ==========================================
    // READING VALIDATION
    // ==========================================

    public function test_final_reading_cannot_be_lower_than_initial_reading(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $data = $this->validReplacementData(
            $oldMeter,
            $newMeter,
            [
                'old_final_reading' => '50.000',
            ]
        );

        $this->assertValidationFailure(
            $data,
            $admin,
            'old_final_reading'
        );
    }

    public function test_final_reading_cannot_be_lower_than_latest_accepted_reading(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        MeterReading::create([
            'meter_number' => $oldMeter->meter_number,
            'billing_period' => now()->startOfMonth()->toDateString(),
            'reading_type' => ReadingType::REGULAR,
            'previous_reading_id' => null,
            'previous_reading' => '100.000',
            'current_reading' => '175.000',
            'consumption' => '75.000',
            'reading_date' => now()->subDay()->toDateString(),
            'status' => ReadingStatus::SUBMITTED,
            'is_abnormal' => false,
            'remarks' => 'Accepted meter reading.',
            'recorded_by' => $admin->id,
        ]);

        $data = $this->validReplacementData(
            $oldMeter,
            $newMeter,
            [
                'old_final_reading' => '150.000',
            ]
        );

        $this->assertValidationFailure(
            $data,
            $admin,
            'old_final_reading'
        );
    }

    public function test_flagged_reading_blocks_replacement_until_resolved(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        MeterReading::create([
            'meter_number' => $oldMeter->meter_number,
            'billing_period' => now()->startOfMonth()->toDateString(),
            'reading_type' => ReadingType::REGULAR,
            'previous_reading_id' => null,
            'previous_reading' => '100.000',
            'current_reading' => '500.000',
            'consumption' => '400.000',
            'reading_date' => now()->subDay()->toDateString(),
            'status' => ReadingStatus::FLAGGED,
            'is_abnormal' => true,
            'remarks' => 'Abnormal reading.',
            'recorded_by' => $admin->id,
        ]);

        $this->assertValidationFailure(
            $this->validReplacementData($oldMeter, $newMeter), $admin, 'old_final_reading'
        );
        $this->assertDatabaseCount('meter_replacements', 0);
        $this->assertDatabaseMissing('concessionaires', ['meter_number' => $newMeter->meter_number]);
    }

    public function test_new_meter_with_existing_readings_is_rejected(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $newMeter->save();
        MeterReading::create([
            'meter_number' => $newMeter->meter_number,
            'billing_period' => now()->startOfMonth()->toDateString(),
            'reading_type' => ReadingType::REGULAR,
            'previous_reading_id' => null,
            'previous_reading' => '0.000',
            'current_reading' => '25.000',
            'consumption' => '25.000',
            'reading_date' => now()->subDay()->toDateString(),
            'status' => ReadingStatus::SUBMITTED,
            'is_abnormal' => false,
            'remarks' => 'Existing reading.',
            'recorded_by' => $admin->id,
        ]);

        $this->assertValidationFailure(
            $this->validReplacementData(
                $oldMeter,
                $newMeter
            ),
            $admin,
            'new_meter_number'
        );
    }

    public function test_reading_with_more_than_three_decimal_places_is_rejected(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $data = $this->validReplacementData(
            $oldMeter,
            $newMeter,
            [
                'old_final_reading' => '150.1234',
            ]
        );

        $this->assertValidationFailure(
            $data,
            $admin,
            'old_final_reading'
        );
    }

    public function test_negative_reading_is_rejected(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $data = $this->validReplacementData(
            $oldMeter,
            $newMeter,
            [
                'new_initial_reading' => '-1.000',
            ]
        );

        $this->assertValidationFailure(
            $data,
            $admin,
            'new_initial_reading'
        );
    }

    // ==========================================
    // DUPLICATE VALIDATION
    // ==========================================

    public function test_old_meter_cannot_be_replaced_twice(): void
    {
        [
            $admin,
            $connection,
            $classification,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $this->replacementService->replace(
            $this->validReplacementData(
                $oldMeter,
                $newMeter
            ),
            $admin
        );

        $thirdMeter = $this->createMeter(
            $admin,
            $connection,
            $classification,
            '0000777777'
        );

        $this->assertValidationFailure(
            $this->validReplacementData(
                $oldMeter,
                $thirdMeter
            ),
            $admin,
            'old_meter_number'
        );
    }

    public function test_new_meter_cannot_be_used_twice(): void
    {
        [
            $admin,
            $connection,
            $classification,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $this->replacementService->replace(
            $this->validReplacementData(
                $oldMeter,
                $newMeter
            ),
            $admin
        );

        $this->assertValidationFailure(
            $this->validReplacementData($newMeter, $oldMeter), $admin, 'new_meter_number'
        );
    }

    public function test_short_replacement_reason_is_rejected(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $data = $this->validReplacementData(
            $oldMeter,
            $newMeter,
            [
                'reason' => 'Bad',
            ]
        );

        $this->assertValidationFailure(
            $data,
            $admin,
            'reason'
        );
    }

    public function test_empty_replacement_reason_is_rejected(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $data = $this->validReplacementData(
            $oldMeter,
            $newMeter,
            [
                'reason' => '',
            ]
        );

        $this->assertValidationFailure(
            $data,
            $admin,
            'reason'
        );
    }

    public function test_replacement_reason_exceeding_limit_is_rejected(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $data = $this->validReplacementData(
            $oldMeter,
            $newMeter,
            [
                'reason' => str_repeat('A', 1001),
            ]
        );

        $this->assertValidationFailure(
            $data,
            $admin,
            'reason'
        );
    }

    // ==========================================
    // EMPLOYEE VALIDATION
    // ==========================================

    public function test_unpersisted_employee_cannot_record_replacement(): void
    {
        [
            ,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $unpersistedAdmin = new User([
            'name' => 'Unpersisted Admin',
        ]);

        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->replacementService->replace(
            $this->validReplacementData(
                $oldMeter,
                $newMeter
            ),
            $unpersistedAdmin
        );
    }

    // ==========================================
    // AUDIT LOGGING
    // ==========================================

    public function test_successful_replacement_creates_audit_record(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $replacement = $this->replacementService->replace(
            $this->validReplacementData(
                $oldMeter,
                $newMeter
            ),
            $admin,
            '127.0.0.1'
        );

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'CREATE',
            'entity_type' => 'METER_REPLACEMENT',
            'entity_key' => (string) $replacement->id,
        ]);
    }

    public function test_failed_replacement_does_not_create_audit_record(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        try {
            $this->replacementService->replace(
                $this->validReplacementData(
                    $oldMeter,
                    $newMeter,
                    [
                        'old_final_reading' => '10.000',
                    ]
                ),
                $admin
            );
        } catch (ValidationException) {
            // Expected validation failure.
        }

        $this->assertDatabaseCount('activity_logs', 0);
    }

    // ==========================================
    // TRANSACTION AND HISTORY
    // ==========================================

    public function test_replacement_creates_only_one_history_record(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $this->replacementService->replace(
            $this->validReplacementData(
                $oldMeter,
                $newMeter
            ),
            $admin
        );

        $this->assertDatabaseCount(
            'meter_replacements',
            1
        );
    }

    public function test_replacement_preserves_final_and_initial_readings(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        $replacement = $this->replacementService->replace(
            $this->validReplacementData(
                $oldMeter,
                $newMeter,
                [
                    'old_final_reading' => '250.750',
                    'new_initial_reading' => '10.250',
                ]
            ),
            $admin
        );

        $this->assertSame(
            '250.750',
            $replacement->old_final_reading
        );

        $this->assertSame(
            '10.250',
            $replacement->new_initial_reading
        );
    }

    public function test_failed_replacement_does_not_change_meter_statuses(): void
    {
        [
            $admin,
            ,
            ,
            $oldMeter,
            $newMeter,
        ] = $this->createDependencies();

        try {
            $this->replacementService->replace(
                $this->validReplacementData(
                    $oldMeter,
                    $newMeter,
                    [
                        'old_final_reading' => '10.000',
                    ]
                ),
                $admin
            );
        } catch (ValidationException) {
            // Expected validation failure.
        }

        $this->assertDatabaseHas('concessionaires', [
            'meter_number' => $oldMeter->meter_number,
            'status' => MeterStatus::ACTIVE->value,
        ]);

        $this->assertDatabaseMissing('concessionaires', [
            'meter_number' => $newMeter->meter_number,
        ]);

        $this->assertDatabaseCount(
            'meter_replacements',
            0
        );
    }
    public function test_http_replacement_creates_both_actual_reading_links_and_preserves_connection(): void
    {
        [$admin, $connection, $classification, $oldMeter, $newMeter] = $this->createDependencies();
        $this->actingAs($admin)->get(route('meter-replacements.create'))->assertOk();
        $this->post(route('meter-replacements.store'), $this->validReplacementData($oldMeter, $newMeter, [
            'old_final_reading' => '110.000',
            'new_initial_reading' => '3.000',
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $replacement = MeterReplacement::query()->sole();
        $this->assertSame($connection->id, $replacement->service_connection_id);
        $this->assertSame(ReadingType::REPLACEMENT_FINAL, $replacement->finalReading->reading_type);
        $this->assertSame('10.000', $replacement->finalReading->consumption);
        $this->assertTrue($replacement->finalReading->isBillable());
        $this->assertSame(ReadingType::INITIAL, $replacement->baselineReading->reading_type);
        $this->assertFalse($replacement->baselineReading->isBillable());
        $this->assertSame('3.000', $replacement->baselineReading->current_reading);
        $this->assertSame('3.000', $replacement->newMeter->initial_reading);
        $this->assertSame($classification->id, $replacement->newMeter->classification_id);
        $this->assertDatabaseHas('classification_histories', [
            'meter_number' => $newMeter->meter_number,
            'new_classification_id' => $classification->id,
        ]);
        $this->assertSame(1, $connection->concessionaires()->where('status', '!=', 'REPLACED')->count());
        $this->assertSame(1, $connection->fresh()->current_ownership_version);
    }

    public function test_existing_meter_number_cannot_be_reused_even_if_active_and_unused(): void
    {
        [$admin, $connection, $classification, $oldMeter, $newMeter] = $this->createDependencies();
        $newMeter->save();
        $this->assertValidationFailure($this->validReplacementData($oldMeter, $newMeter), $admin, 'new_meter_number');
        $this->assertDatabaseCount('meter_replacements', 0);
    }

    public function test_new_meter_number_cannot_be_preexisting_on_another_connection(): void
    {
        [$admin, $connection, $classification, $oldMeter, $newMeter] = $this->createDependencies();
        $other = ServiceConnection::create([
            'connection_number' => 'SC-OTHER', 'service_address' => 'Other street',
            'barangay' => 'Doongan', 'connection_date' => now()->subMonths(2)->toDateString(),
            'status' => ConnectionStatus::ACTIVE, 'registered_by' => $admin->id, 'current_ownership_version' => 1,
        ]);
        $newMeter->service_connection_id = $other->id;
        $newMeter->save();
        $this->assertValidationFailure($this->validReplacementData($oldMeter, $newMeter), $admin, 'new_meter_number');
    }

    public function test_audit_failure_rolls_back_final_reading_and_new_meter(): void
    {
        [$admin, $connection, $classification, $oldMeter, $newMeter] = $this->createDependencies();
        // Invalid IP is rejected by the real audit service after the writes.
        try {
            $this->replacementService->replace($this->validReplacementData($oldMeter, $newMeter), $admin, 'invalid-ip');
            $this->fail('Expected audit failure.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertStringContainsString('IP', $exception->getMessage());
        }
        $this->assertDatabaseCount('meter_replacements', 0);
        $this->assertDatabaseCount('meter_readings', 0);
        $this->assertDatabaseMissing('concessionaires', ['meter_number' => $newMeter->meter_number]);
        $this->assertSame(MeterStatus::ACTIVE, $oldMeter->fresh()->status);
    }

}
