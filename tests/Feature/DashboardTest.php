<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_can_view_dashboard(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Administrator Workspace')
            ->assertSee('Active Employee Distribution')
            ->assertSee('User Management')
            ->assertSee('employee-distribution-chart');
    }

    public function test_collector_can_view_dashboard(): void
    {
        $collector = User::factory()->collector()->create();

        $this->actingAs($collector)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Collector Workspace')
            ->assertSee('Daily Collections')
            ->assertDontSee('User Management')
            ->assertDontSee('employee-distribution-chart');
    }

    public function test_treasurer_can_view_dashboard(): void
    {
        $treasurer = User::factory()->treasurer()->create();

        $this->actingAs($treasurer)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Treasurer Workspace')
            ->assertSee('Pending Reconciliation')
            ->assertDontSee('User Management');
    }

    public function test_meter_reader_can_view_dashboard(): void
    {
        $reader = User::factory()->meterReader()->create();

        $this->actingAs($reader)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Meter Reader Workspace')
            ->assertSee('Reading Workload')
            ->assertDontSee('Payments and Receipts')
            ->assertDontSee('User Management')
            ->assertDontSee('Monthly Billing');
    }

    public function test_employee_chart_uses_active_database_records(): void
    {
        $admin = User::factory()->admin()->create();

        User::factory()->collector()->count(2)->create();
        User::factory()->treasurer()->create();
        User::factory()->meterReader()->count(3)->create();

        User::factory()->collector()->inactive()->create();

        $response = $this->actingAs($admin)
            ->get(route('dashboard'));

        $response->assertOk();

        $response->assertViewHas(
            'employeeDistribution',
            fn ($distribution) =>
                $distribution['values'] === [1, 2, 1, 3]
        );

        $response->assertViewHas(
            'statistics',
            fn ($statistics) =>
                $statistics[0]['value'] === 7
        );
    }

    public function test_empty_collector_dashboard_displays_real_zero_totals(): void
    {
        $collector = User::factory()->collector()->create();

        $response = $this->actingAs($collector)
            ->get(route('dashboard'));

        $response->assertOk();

        $response->assertViewHas(
            'statistics',
            fn ($statistics) =>
                collect($statistics)->every(
                    fn ($statistic) => $statistic['value'] === 0 || $statistic['value'] === '₱0.00'
                )
        );
    }
}
