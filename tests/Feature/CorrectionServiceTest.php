<?php

namespace Tests\Feature;

use App\Enums\CorrectionStatus;
use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\CorrectionRequest;
use App\Models\User;
use App\Services\CorrectionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

class CorrectionServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): CorrectionService
    {
        return app(CorrectionService::class);
    }

    private function submitRequest(
        ?User $requester = null,
    ): CorrectionRequest {
        return $this->service()->submit(
            requester: $requester ?? User::factory()->collector()->create(),
            entityType: 'meter_readings',
            entityKey: '000123',
            correctionType: 'READING_CORRECTION',
            reason: 'Incorrect reading was recorded.',
            requestedChanges: [
                'reading' => '125.000',
            ],
            originalValues: [
                'reading' => '152.000',
            ],
            ipAddress: '127.0.0.1',
        );
    }

    public function test_collector_can_submit_correction_request(): void
    {
        $collector = User::factory()->collector()->create();

        $request = $this->submitRequest($collector);

        $this->assertSame(
            CorrectionStatus::PENDING,
            $request->status
        );

        $this->assertEquals(
            $collector->id,
            $request->requested_by
        );

        $this->assertSame('000123', $request->entity_key);

        $this->assertDatabaseCount('correction_requests', 1);
    }

    public function test_treasurer_can_submit_correction_request(): void
    {
        $treasurer = User::factory()->treasurer()->create();

        $request = $this->submitRequest($treasurer);

        $this->assertSame(
            CorrectionStatus::PENDING,
            $request->status
        );
    }

    public function test_meter_reader_can_submit_correction_request(): void
    {
        $reader = User::factory()->meterReader()->create();

        $request = $this->submitRequest($reader);

        $this->assertSame(
            CorrectionStatus::PENDING,
            $request->status
        );
    }

    public function test_administrator_cannot_submit_correction_request(): void
    {
        $admin = User::factory()->admin()->create();

        $this->expectException(AuthorizationException::class);

        $this->submitRequest($admin);
    }

    public function test_inactive_staff_cannot_submit_request(): void
    {
        $collector = User::factory()
            ->collector()
            ->inactive()
            ->create();

        $this->expectException(AuthorizationException::class);

        $this->submitRequest($collector);
    }

    public function test_staff_with_temporary_password_cannot_submit(): void
    {
        $collector = User::factory()
            ->collector()
            ->requiresPasswordChange()
            ->create();

        $this->expectException(AuthorizationException::class);

        $this->submitRequest($collector);
    }

    public function test_original_and_requested_values_are_preserved(): void
    {
        $request = $this->submitRequest();

        $this->assertSame(
            ['reading' => '152.000'],
            $request->original_values
        );

        $this->assertSame(
            ['reading' => '125.000'],
            $request->requested_changes
        );
    }

    public function test_correction_numbers_are_sequential(): void
    {
        $this->travelTo(
            now('Asia/Manila')->setDate(2026, 12, 15)
        );

        $first = $this->submitRequest();
        $second = $this->submitRequest();

        $this->assertSame(
            'AQ-COR-202612-00001',
            $first->number
        );

        $this->assertSame(
            'AQ-COR-202612-00002',
            $second->number
        );
    }

    public function test_number_sequence_restarts_each_month(): void
    {
        $this->travelTo(
            now('Asia/Manila')->setDate(2026, 12, 15)
        );

        $first = $this->submitRequest();

        $this->travelTo(
            now('Asia/Manila')->setDate(2027, 1, 15)
        );

        $second = $this->submitRequest();

        $this->assertSame(
            'AQ-COR-202612-00001',
            $first->number
        );

        $this->assertSame(
            'AQ-COR-202701-00001',
            $second->number
        );
    }

    public function test_submission_creates_audit_record(): void
    {
        $request = $this->submitRequest();

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $request->requested_by,
            'action' => 'CORRECTION_REQUESTED',
            'entity_type' => 'correction_requests',
            'entity_key' => (string) $request->id,
        ]);
    }

    public function test_administrator_can_approve_pending_request(): void
    {
        $admin = User::factory()->admin()->create();

        $request = $this->submitRequest();

        $approved = $this->service()->approve(
            reviewer: $admin,
            correctionRequestId: $request->id,
            reviewNotes: 'Supporting information verified.',
        );

        $this->assertSame(
            CorrectionStatus::APPROVED,
            $approved->status
        );

        $this->assertEquals(
            $admin->id,
            $approved->reviewed_by
        );

        $this->assertNotNull($approved->reviewed_at);
        $this->assertNull($approved->executed_at);
        $this->assertNull($approved->executed_by);
    }

    public function test_approval_creates_audit_record(): void
    {
        $admin = User::factory()->admin()->create();

        $request = $this->submitRequest();

        $this->service()->approve(
            reviewer: $admin,
            correctionRequestId: $request->id,
        );

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'CORRECTION_APPROVED',
            'entity_type' => 'correction_requests',
            'entity_key' => (string) $request->id,
        ]);
    }

    public function test_staff_cannot_approve_correction(): void
    {
        $collector = User::factory()->collector()->create();

        $request = $this->submitRequest();

        $this->expectException(AuthorizationException::class);

        $this->service()->approve(
            reviewer: $collector,
            correctionRequestId: $request->id,
        );
    }

    public function test_inactive_administrator_cannot_approve(): void
    {
        $admin = User::factory()
            ->admin()
            ->inactive()
            ->create();

        $request = $this->submitRequest();

        $this->expectException(AuthorizationException::class);

        $this->service()->approve(
            reviewer: $admin,
            correctionRequestId: $request->id,
        );
    }

    public function test_administrator_with_temporary_password_cannot_approve(): void
    {
        $admin = User::factory()
            ->admin()
            ->requiresPasswordChange()
            ->create();

        $request = $this->submitRequest();

        $this->expectException(AuthorizationException::class);

        $this->service()->approve(
            reviewer: $admin,
            correctionRequestId: $request->id,
        );
    }

    public function test_administrator_cannot_approve_own_request(): void
    {
        $collector = User::factory()->collector()->create();

        $request = $this->submitRequest($collector);

        $collector->forceFill([
            'role' => UserRole::ADMIN,
            'designation' => null,
        ])->save();

        $this->expectException(AuthorizationException::class);

        $this->service()->approve(
            reviewer: $collector,
            correctionRequestId: $request->id,
        );
    }

    public function test_administrator_can_reject_pending_request(): void
    {
        $admin = User::factory()->admin()->create();

        $request = $this->submitRequest();

        $rejected = $this->service()->reject(
            reviewer: $admin,
            correctionRequestId: $request->id,
            reviewNotes: 'Insufficient supporting information.',
        );

        $this->assertSame(
            CorrectionStatus::REJECTED,
            $rejected->status
        );

        $this->assertSame(
            'Insufficient supporting information.',
            $rejected->review_notes
        );

        $this->assertNotNull($rejected->reviewed_at);
    }

    public function test_rejection_requires_review_notes(): void
    {
        $admin = User::factory()->admin()->create();

        $request = $this->submitRequest();

        $this->expectException(ValidationException::class);

        $this->service()->reject(
            reviewer: $admin,
            correctionRequestId: $request->id,
            reviewNotes: '   ',
        );
    }

    public function test_rejection_creates_audit_record(): void
    {
        $admin = User::factory()->admin()->create();

        $request = $this->submitRequest();

        $this->service()->reject(
            reviewer: $admin,
            correctionRequestId: $request->id,
            reviewNotes: 'Invalid supporting information.',
        );

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'CORRECTION_REJECTED',
            'entity_type' => 'correction_requests',
            'entity_key' => (string) $request->id,
        ]);
    }

    public function test_approved_request_cannot_be_approved_again(): void
    {
        $admin = User::factory()->admin()->create();

        $request = $this->submitRequest();

        $this->service()->approve(
            reviewer: $admin,
            correctionRequestId: $request->id,
        );

        $this->expectException(ValidationException::class);

        $this->service()->approve(
            reviewer: $admin,
            correctionRequestId: $request->id,
        );
    }

    public function test_rejected_request_cannot_be_approved(): void
    {
        $admin = User::factory()->admin()->create();

        $request = $this->submitRequest();

        $this->service()->reject(
            reviewer: $admin,
            correctionRequestId: $request->id,
            reviewNotes: 'Invalid request.',
        );

        $this->expectException(ValidationException::class);

        $this->service()->approve(
            reviewer: $admin,
            correctionRequestId: $request->id,
        );
    }

    public function test_original_request_details_cannot_be_modified(): void
    {
        $request = $this->submitRequest();

        $this->expectException(LogicException::class);

        $request->update([
            'reason' => 'Modified reason.',
        ]);
    }

    public function test_correction_request_cannot_be_deleted(): void
    {
        $request = $this->submitRequest();

        $this->expectException(LogicException::class);

        $request->delete();
    }

    public function test_pending_request_cannot_transition_directly_to_executed(): void
    {
        $request = $this->submitRequest();

        $this->expectException(LogicException::class);

        $request->forceFill([
            'status' => CorrectionStatus::EXECUTED,
        ])->save();
    }

    public function test_employee_relationships_are_available(): void
    {
        $collector = User::factory()->collector()->create();
        $admin = User::factory()->admin()->create();

        $request = $this->submitRequest($collector);

        $approved = $this->service()->approve(
            reviewer: $admin,
            correctionRequestId: $request->id,
        );

        $this->assertTrue(
            $approved->requester->is($collector)
        );

        $this->assertTrue(
            $approved->reviewer->is($admin)
        );

        $this->assertNull($approved->executor);
    }

    public function test_submission_rolls_back_when_audit_fails(): void
    {
        $collector = User::factory()->collector()->create();

        try {
            $this->service()->submit(
                requester: $collector,
                entityType: 'meter_readings',
                entityKey: '000123',
                correctionType: 'READING_CORRECTION',
                reason: 'Incorrect reading.',
                requestedChanges: [
                    'reading' => '125.000',
                ],
                originalValues: [
                    'reading' => '152.000',
                ],
                ipAddress: 'invalid-ip-address',
            );

            $this->fail('Expected audit validation failure.');
        } catch (InvalidArgumentException $exception) {
            $this->assertDatabaseCount(
                'correction_requests',
                0
            );

            $this->assertDatabaseCount(
                'activity_logs',
                0
            );
        }
    }

    public function test_approval_rolls_back_when_audit_fails(): void
    {
        $admin = User::factory()->admin()->create();

        $request = $this->submitRequest();

        try {
            $this->service()->approve(
                reviewer: $admin,
                correctionRequestId: $request->id,
                ipAddress: 'invalid-ip-address',
            );

            $this->fail('Expected audit validation failure.');
        } catch (InvalidArgumentException $exception) {
            $request->refresh();

            $this->assertSame(
                CorrectionStatus::PENDING,
                $request->status
            );

            $this->assertNull($request->reviewed_by);

            $this->assertNull($request->reviewed_at);

            $this->assertSame(
                0,
                ActivityLog::query()
                    ->where('action', 'CORRECTION_APPROVED')
                    ->count()
            );
        }
    }
}
