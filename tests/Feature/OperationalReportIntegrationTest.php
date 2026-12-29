<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Concessionaire;
use App\Models\ConcessionaireClassification;
use App\Models\MeterIssue;
use App\Models\MeterReading;
use App\Models\ServiceConnection;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperationalReportIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Concessionaire $meter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-06-20 03:00:00', 'UTC'));
        $this->admin = User::factory()->admin()->create();
        $classification = ConcessionaireClassification::create([
            'code' => 'RES', 'name' => 'Residential', 'status' => 'ACTIVE', 'created_by' => $this->admin->id,
        ]);
        $connection = ServiceConnection::create([
            'connection_number' => 'REPORT-CONNECTION-01', 'service_address' => 'Demo Street',
            'barangay' => 'Demo Barangay', 'connection_date' => '2026-01-01',
            'status' => 'ACTIVE', 'registered_by' => $this->admin->id,
        ]);
        $this->meter = Concessionaire::create([
            'meter_number' => '00019941', 'service_connection_id' => $connection->id,
            'classification_id' => $classification->id, 'first_name' => 'Report',
            'last_name' => 'Customer', 'contact_number' => '09999999999', 'installation_date' => '2026-01-01',
            'initial_reading' => '0.000', 'status' => 'ACTIVE', 'registered_by' => $this->admin->id,
        ]);
    }

    private function reading(User $reader, string $period, string $day, string $amount): void
    {
        MeterReading::create([
            'meter_number' => $this->meter->meter_number, 'billing_period' => $period,
            'reading_type' => 'REGULAR', 'previous_reading' => '0.000',
            'current_reading' => $amount, 'consumption' => $amount,
            'reading_date' => $day, 'status' => 'SUBMITTED',
            'recorded_by' => $reader->id,
        ]);
    }

    private function issue(User $reader, string $type): void
    {
        MeterIssue::create([
            'meter_number' => $this->meter->meter_number, 'issue_type' => $type,
            'description' => 'Demo report', 'reported_at' => '2026-06-20', 'status' => 'REPORTED',
            'reported_by' => $reader->id,
        ]);
    }

    public function test_master_list_and_connection_report_use_filtered_current_records(): void
    {
        $this->actingAs($this->admin);
        $parameters = ['tab'=>'master','filters'=>['meter_number'=>$this->meter->meter_number]];
        foreach (['index','print','export'] as $endpoint) {
            $this->get(route('operational-reports.'.$endpoint, $parameters))
                ->assertOk()->assertSee('00019941')->assertSee('Report Customer')
                ->assertDontSee('09999999999');
        }
        $this->get(route('operational-reports.index',['tab'=>'connections']))
            ->assertOk()->assertSee('REPORT-CONNECTION-01')->assertSee('Demo Barangay');
        $this->get(route('operational-reports.index',['tab'=>'master','filters'=>['status'=>'REPLACED']]))
            ->assertOk()->assertSee('No records match your filters.')->assertDontSee('Report Customer');
    }

    public function test_reading_report_scopes_all_outputs_to_recording_employee(): void
    {
        $reader = User::factory()->meterReader()->create();
        $other = User::factory()->meterReader()->create();
        $this->reading($reader,'2026-06-01','2026-06-20','47.123');
        $this->reading($other,'2026-05-01','2026-05-20','91.456');
        $parameters = ['tab'=>'readings','from'=>'2026-05-01','through'=>'2026-06-20'];
        foreach (['index','print','export'] as $endpoint) {
            $this->actingAs($reader)->get(route('operational-reports.'.$endpoint, $parameters))
                ->assertOk()->assertSee('47.123')->assertDontSee('91.456');
            $this->actingAs($this->admin)->get(route('operational-reports.'.$endpoint, $parameters))
                ->assertOk()->assertSee('47.123')->assertSee('91.456');
        }
        $this->actingAs($reader)->get(route('operational-reports.index'))->assertOk()
            ->assertSee('My recorded readings')->assertDontSee('Financial reports');
    }

    public function test_issue_report_is_scoped_by_reporter_and_date(): void
    {
        $reader = User::factory()->meterReader()->create();
        $other = User::factory()->meterReader()->create();
        $this->issue($reader,'LEAKAGE');
        $this->issue($other,'TAMPERING');
        $parameters = ['tab'=>'issues','from'=>'2026-06-20','through'=>'2026-06-20'];
        foreach (['index','print','export'] as $endpoint) {
            $this->actingAs($reader)->get(route('operational-reports.'.$endpoint, $parameters))
                ->assertOk()->assertSee('LEAKAGE')->assertDontSee('TAMPERING');
        }
        $this->actingAs($reader)->get(route('operational-reports.index',['tab'=>'issues','from'=>'2026-06-19','through'=>'2026-06-19']))
            ->assertOk()->assertDontSee('LEAKAGE');
    }

    public function test_role_restrictions_apply_to_all_operational_routes(): void
    {
        $reader = User::factory()->meterReader()->create();
        $treasurer = User::factory()->treasurer()->create();
        $collector = User::factory()->collector()->create();
        foreach (['index','print','export'] as $endpoint) {
            $this->actingAs($collector)->get(route('operational-reports.'.$endpoint,['tab'=>'readings']))->assertForbidden();
            foreach (['master','connections','audit'] as $tab) {
                $this->actingAs($reader)->get(route('operational-reports.'.$endpoint,['tab'=>$tab]))->assertForbidden();
            }
            $this->actingAs($treasurer)->get(route('operational-reports.'.$endpoint,['tab'=>'audit']))->assertForbidden();
            $this->get(route('operational-reports.'.$endpoint,['tab'=>'readings']))->assertOk();
        }
    }

    public function test_audit_export_limits_fields_to_metadata_and_protects_formulas(): void
    {
        ActivityLog::create([
            'user_id'=>$this->admin->id,'actor_role'=>'ADMIN','action'=>'REPORT_TEST',
            'entity_type'=>'Demo','entity_key'=>'=REPORT_TEST_FORMULA','description'=>'PRIVATE_REPORT_TEST_DESCRIPTION',
            'old_values'=>['private'=>'PRIVATE_REPORT_TEST_VALUE'],
            'ip_address'=>'192.0.2.123',
        ]);
        $parameters = ['tab'=>'audit','from'=>'2026-06-20','through'=>'2026-06-20','filters'=>['action'=>'REPORT_TEST']];
        $this->actingAs($this->admin)->get(route('operational-reports.index',$parameters))
            ->assertOk()->assertSee('REPORT_TEST')->assertDontSee('PRIVATE_REPORT_TEST_VALUE');
        $response = $this->get(route('operational-reports.export',$parameters));
        $response->assertOk()->assertDontSee('PRIVATE_REPORT_TEST_DESCRIPTION')
            ->assertDontSee('PRIVATE_REPORT_TEST_VALUE')->assertDontSee('192.0.2.123');
        $this->assertStringContainsString("'=REPORT_TEST_FORMULA", $response->getContent());
    }

    public function test_invalid_operational_dates_and_filters_are_rejected(): void
    {
        $this->actingAs($this->admin)->getJson(route('operational-reports.index',['tab'=>'readings','from'=>'2026-06-21','through'=>'2026-06-20']))
            ->assertUnprocessable();
        $this->getJson(route('operational-reports.export',['tab'=>'issues','filters'=>['actor_id'=>1]]))->assertUnprocessable();
        $this->getJson(route('operational-reports.print',['tab'=>'master','from'=>'2026-06-01']))->assertUnprocessable();
    }

    public function test_meter_reader_dashboard_counts_only_own_readings_and_open_issues(): void
    {
        $reader = User::factory()->meterReader()->create();
        $other = User::factory()->meterReader()->create();
        $this->reading($reader,'2026-06-01','2026-06-20','47.123');
        $this->reading($other,'2026-05-01','2026-06-20','91.456');
        $this->issue($reader,'LEAKAGE');
        $this->issue($other,'TAMPERING');
        $this->actingAs($reader)->get(route('dashboard'))->assertOk()
            ->assertViewHas('statistics', fn ($statistics) => array_column($statistics,'value') === [1,1,0,1])
            ->assertViewHas('recentReadings', fn ($readings) => $readings->count() === 1 && $readings->every(fn ($reading) => $reading->recorded_by === $reader->id))
            ->assertSee('Recent Meter Readings')->assertSee('47.123')->assertDontSee('91.456')->assertDontSee('Monthly Billing');
    }
}
