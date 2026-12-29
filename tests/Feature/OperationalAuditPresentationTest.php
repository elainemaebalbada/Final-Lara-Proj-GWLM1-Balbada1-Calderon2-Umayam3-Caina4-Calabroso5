<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use App\Support\OperationalAuditPresentation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperationalAuditPresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_operational_audit_displays_friendly_metadata_and_preserves_raw_csv(): void
    {
        $admin = User::factory()->admin()->create();
        $employee = User::factory()->meterReader()->create([
            'first_name' => 'Review',
            'middle_name' => null,
            'last_name' => 'Employee',
            'employee_number' => 'AQ-TEST-REVIEW',
        ]);

        $reading = ActivityLog::create([
            'user_id' => $employee->id, 'actor_role' => 'STAFF',
            'actor_designation' => 'METER_READER', 'action' => 'CREATE',
            'entity_type' => 'METER_READING', 'entity_key' => '12345',
            'description' => 'Private audit evidence',
            'new_values' => ['meter_number' => '0000123456', 'private' => 'NOT-FOR-REPORT'],
        ]);
        ActivityLog::create([
            'user_id' => $admin->id, 'actor_role' => 'ADMIN', 'action' => 'BILL_ISSUED',
            'entity_type' => 'bills', 'entity_key' => '42', 'description' => 'Bill issued',
            'new_values' => ['number' => 'BILL-TEST-0001'],
        ]);

        $parameters = ['tab'=>'audit', 'from'=>now('Asia/Manila')->toDateString(), 'through'=>now('Asia/Manila')->toDateString()];
        $this->actingAs($admin)->get(route('operational-reports.index', $parameters))
            ->assertOk()->assertSeeText('Review Employee')->assertSeeText('AQ-TEST-REVIEW')
            ->assertSeeText('Created')->assertSeeText('Bill Issued')->assertSeeText('Meter Reading')
            ->assertSeeText('0000123456')->assertSeeText('BILL-TEST-0001')
            ->assertSee('aq-badge-success')->assertSee(route('activity-logs.show', $reading->id))
            ->assertDontSee('NOT-FOR-REPORT')->assertDontSee('Private audit evidence');

        $filtered = $parameters + ['filters'=>['action'=>'CREATE', 'actor_id'=>$employee->id]];
        $this->get(route('operational-reports.print', $filtered))
            ->assertOk()->assertSeeText('Review Employee')->assertSeeText('Created')
            ->assertSeeText('Meter Reading')->assertDontSee('BILL-TEST-0001')->assertDontSee('NOT-FOR-REPORT')
            ->assertDontSee('METER_READING');
        $this->get(route('operational-reports.export', $filtered))
            ->assertOk()->assertSee('CREATE')->assertSee('METER_READING')->assertSee('12345')
            ->assertDontSee('NOT-FOR-REPORT')->assertDontSee('BILL-TEST-0001');
        $this->actingAs($employee)->get(route('operational-reports.index', $parameters))->assertForbidden();
    }

    public function test_semantic_action_colors_are_distinct_and_unknown_actions_remain_neutral(): void
    {
        foreach ([
            'CREATE'=>'aq-badge-success',
            'SUBMIT'=>'aq-badge-info',
            'BILL_ISSUED'=>'aq-badge-success',
            'UPDATE'=>'aq-badge-warning',
            'PAYMENT_REVERSED'=>'aq-badge-danger',
            'OWNERSHIP_TRANSFER_COMPLETED'=>'bg-violet-100 text-violet-800',
            'FUTURE_MODULE_ACTION'=>'aq-badge-neutral',
        ] as $action => $color) {
            $this->assertSame($color, OperationalAuditPresentation::color($action));
        }
        $this->assertSame('Meter Reading', OperationalAuditPresentation::module('METER_READING'));
        $this->assertSame('Meter Issues', OperationalAuditPresentation::module('MeterIssue'));
        $this->assertSame('Billing', OperationalAuditPresentation::module('bills'));
    }
}
