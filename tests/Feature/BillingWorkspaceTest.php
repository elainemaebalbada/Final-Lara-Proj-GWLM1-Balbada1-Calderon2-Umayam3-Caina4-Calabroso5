<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_billing(): void
    {
        $this->get(route('bills.index'))
            ->assertRedirect(route('login'));
    }

    public function test_financial_roles_can_access_bill_directory(): void
    {
        foreach (['admin', 'collector', 'treasurer'] as $role) {
            $this->actingAs(User::factory()->{$role}()->create())
                ->get(route('bills.index'))
                ->assertOk()
                ->assertViewIs('billing.index')
                ->assertViewHas('activeTab', 'directory')
                ->assertSee('Bill Directory');
        }
    }

    public function test_treasurer_can_access_bill_generation(): void
    {
        $this->actingAs(User::factory()->treasurer()->create())
            ->get(route('bills.index', [
                'tab' => 'generation',
            ]))
            ->assertOk()
            ->assertSee('Bill Generation')
            ->assertSee('Bill Preview')
            ->assertDontSee('Override Reason');
    }

    public function test_administrator_generation_displays_override_requirement(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('bills.index', [
                'tab' => 'generation',
            ]))
            ->assertOk()
            ->assertSee('Administrator bill generation requires')
            ->assertSee('Override Reason');
    }

    public function test_collector_cannot_access_bill_generation(): void
    {
        $this->actingAs(User::factory()->collector()->create())
            ->get(route('bills.index'))
            ->assertOk()
            ->assertDontSee('Generate Bills');

        $this->get(route('bills.index', [
            'tab' => 'generation',
        ]))
            ->assertForbidden();
    }

    public function test_meter_reader_cannot_access_billing(): void
    {
        $this->actingAs(User::factory()->meterReader()->create())
            ->get(route('bills.index'))
            ->assertForbidden();
    }

    public function test_invalid_billing_tab_returns_not_found(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('bills.index', [
                'tab' => 'invalid',
            ]))
            ->assertNotFound();
    }

    public function test_empty_billing_directory_is_explicit(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('bills.index'))
            ->assertOk()
            ->assertViewHas('dataAvailable', true)
            ->assertDontSee('Billing data integration pending')
            ->assertSee('No bills match your filters.')
            ->assertDontSee('Sample data only');
    }

    public function test_issue_status_and_settlement_are_separate(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('bills.index'))
            ->assertOk()
            ->assertSee('Issue Status')
            ->assertSee('Settlement')
            ->assertSee('Partially Paid')
            ->assertSee('Cancelled');
    }

    public function test_bill_generation_does_not_accept_post_requests(): void
    {
        $this->actingAs(User::factory()->treasurer()->create())
            ->post(route('bills.index'))
            ->assertStatus(405);
    }

    public function test_inactive_employee_cannot_access_billing(): void
    {
        $this->actingAs(
            User::factory()->treasurer()->inactive()->create()
        )
            ->get(route('bills.index'))
            ->assertRedirect(route('login'));
    }

    public function test_temporary_password_blocks_billing_access(): void
    {
        $this->actingAs(
            User::factory()->treasurer()
                ->requiresPasswordChange()
                ->create()
        )
            ->get(route('bills.index'))
            ->assertRedirect(route('password.change.required'));
    }
}
