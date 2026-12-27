<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReconciliationWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_reconciliation(): void
    {
        $this->get(route('remittances.index'))
            ->assertRedirect(route('login'));
    }

    public function test_administrator_has_read_only_oversight(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('remittances.index'))
            ->assertOk()
            ->assertViewIs('reconciliation.index')
            ->assertViewHas('activeTab', 'verification')
            ->assertViewHas('dataAvailable', false)
            ->assertSee('Administrator oversight')
            ->assertSee('Verification Queue')
            ->assertSee('Reconciliation Discrepancies')
            ->assertDontSee('Submit Remittance');
    }

    public function test_collector_can_access_preparation_and_history(): void
    {
        $collector = User::factory()->collector()->create();

        $this->actingAs($collector)
            ->get(route('remittances.index'))
            ->assertOk()
            ->assertViewHas('activeTab', 'preparation')
            ->assertSee('Remittance Preparation')
            ->assertSee($collector->full_name)
            ->assertSee('Submit Remittance')
            ->assertDontSee('Verification Queue');

        $this->get(route('remittances.index', ['tab' => 'history']))
            ->assertOk()
            ->assertSee('Remittance History')
            ->assertSee('Your remittance records');
    }

    public function test_collector_cannot_access_verification(): void
    {
        $this->actingAs(User::factory()->collector()->create())
            ->get(route('remittances.index', [
                'tab' => 'verification',
            ]))
            ->assertForbidden();
    }

    public function test_treasurer_can_access_verification_and_history(): void
    {
        $this->actingAs(User::factory()->treasurer()->create())
            ->get(route('remittances.index'))
            ->assertOk()
            ->assertViewHas('activeTab', 'verification')
            ->assertSee('Verification Queue')
            ->assertSee('Reconciliation Discrepancies');

        $this->get(route('remittances.index', [
            'tab' => 'history',
        ]))->assertOk();
    }

    public function test_treasurer_and_administrator_cannot_prepare_remittance(): void
    {
        foreach (['admin', 'treasurer'] as $role) {
            $this->actingAs(User::factory()->{$role}()->create())
                ->get(route('remittances.index', [
                    'tab' => 'preparation',
                ]))
                ->assertForbidden();
        }
    }

    public function test_meter_reader_cannot_access_reconciliation(): void
    {
        $this->actingAs(User::factory()->meterReader()->create())
            ->get(route('remittances.index'))
            ->assertForbidden();
    }

    public function test_invalid_tab_returns_not_found(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('remittances.index', [
                'tab' => 'invalid',
            ]))
            ->assertNotFound();
    }

    public function test_financial_data_unavailability_is_explicit(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('remittances.index'))
            ->assertOk()
            ->assertViewHas('dataAvailable', false)
            ->assertSee('Financial data integration pending')
            ->assertSee('No remittance data available.')
            ->assertDontSee('Sample data only');
    }

    public function test_remittance_submission_is_not_yet_available(): void
    {
        $this->actingAs(User::factory()->collector()->create())
            ->post(route('remittances.index'))
            ->assertStatus(405);
    }

    public function test_inactive_employee_cannot_access_reconciliation(): void
    {
        $this->actingAs(
            User::factory()->treasurer()->inactive()->create()
        )->get(route('remittances.index'))
            ->assertRedirect(route('login'));
    }

    public function test_temporary_password_employee_cannot_access_reconciliation(): void
    {
        $this->actingAs(
            User::factory()->collector()
                ->requiresPasswordChange()
                ->create()
        )->get(route('remittances.index'))
            ->assertRedirect(route('password.change.required'));
    }
}
