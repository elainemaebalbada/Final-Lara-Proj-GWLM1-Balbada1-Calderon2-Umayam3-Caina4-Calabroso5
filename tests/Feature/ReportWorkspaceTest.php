<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_financial_roles_can_access_reports(): void
    {
        foreach (['admin', 'collector', 'treasurer'] as $role) {
            $employee = User::factory()->{$role}()->create();

            $this->actingAs($employee)
                ->get(route('reports.index'))
                ->assertOk()
                ->assertSee('Reports and Analytics')
                ->assertSee('Financial data integration pending')
                ->assertSee('Report data unavailable')
                ->assertSee('id="aquora-sidebar"', false)
                ->assertDontSee('Sample data only');
        }
    }

    public function test_administrator_can_open_all_report_categories(): void
    {
        $employee = User::factory()->admin()->create();

        foreach (
            ['collections', 'billing', 'aging', 'reconciliation']
            as $category
        ) {
            $this->actingAs($employee)
                ->get(route('reports.index', ['tab' => $category]))
                ->assertOk()
                ->assertSee('Report data unavailable');
        }
    }

    public function test_collector_is_restricted_to_own_report_categories(): void
    {
        $employee = User::factory()->collector()->create();

        $this->actingAs($employee)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('My collections')
            ->assertDontSee('Billing and Efficiency')
            ->assertDontSee('Outstanding Aging');

        foreach (['billing', 'aging'] as $category) {
            $this->actingAs($employee)
                ->get(route('reports.index', ['tab' => $category]))
                ->assertForbidden();
        }
    }

    public function test_meter_reader_cannot_access_financial_reports(): void
    {
        $employee = User::factory()->meterReader()->create();

        $this->actingAs($employee)
            ->get(route('reports.index'))
            ->assertForbidden();
    }

    public function test_guest_must_authenticate(): void
    {
        $this->get(route('reports.index'))
            ->assertRedirect(route('login'));
    }

    public function test_invalid_report_category_returns_404(): void
    {
        $employee = User::factory()->admin()->create();

        $this->actingAs($employee)
            ->get(route('reports.index', ['tab' => 'invalid']))
            ->assertNotFound();
    }

    public function test_report_route_does_not_accept_post_requests(): void
    {
        $employee = User::factory()->admin()->create();

        $this->actingAs($employee)
            ->post(route('reports.index'))
            ->assertStatus(405);
    }
}
