<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_payments(): void
    {
        $this->get(route('payments.index'))
            ->assertRedirect(route('login'));
    }

    public function test_financial_roles_can_access_payment_history(): void
    {
        foreach (['admin', 'collector', 'treasurer'] as $role) {
            $this->actingAs(User::factory()->{$role}()->create())
                ->get(route('payments.index'))
                ->assertOk()
                ->assertViewIs('payments.index')
                ->assertViewHas('activeTab', 'history')
                ->assertSee('Payment History');
        }
    }

    public function test_collector_can_access_payment_recording(): void
    {
        $collector = User::factory()->collector()->create();

        $this->actingAs($collector)
            ->get(route('payments.index', [
                'tab' => 'record',
            ]))
            ->assertOk()
            ->assertSee('Select Concessionaire')
            ->assertSee('Outstanding Bills')
            ->assertSee('Payment Information')
            ->assertSee($collector->full_name)
            ->assertDontSee('Override Reason');
    }

    public function test_administrator_recording_requires_override(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('payments.index', [
                'tab' => 'record',
            ]))
            ->assertOk()
            ->assertSee('Administrator payment recording requires')
            ->assertSee('Override Reason');
    }

    public function test_treasurer_cannot_access_payment_recording(): void
    {
        $this->actingAs(User::factory()->treasurer()->create())
            ->get(route('payments.index'))
            ->assertOk()
            ->assertDontSee('Record Payment');

        $this->get(route('payments.index', [
            'tab' => 'record',
        ]))
            ->assertForbidden();
    }

    public function test_financial_roles_can_access_receipt_directory(): void
    {
        foreach (['admin', 'collector', 'treasurer'] as $role) {
            $this->actingAs(User::factory()->{$role}()->create())
                ->get(route('payments.index', [
                    'tab' => 'receipts',
                ]))
                ->assertOk()
                ->assertSee('Receipt Directory')
                ->assertSee('Valid Receipts')
                ->assertSee('Voided Receipts');
        }
    }

    public function test_meter_reader_cannot_access_payment_sections(): void
    {
        $this->actingAs(User::factory()->meterReader()->create());

        foreach (['history', 'record', 'receipts'] as $tab) {
            $this->get(route('payments.index', ['tab' => $tab]))
                ->assertForbidden();
        }
    }

    public function test_invalid_tab_returns_not_found(): void
    {
        $this->actingAs(User::factory()->collector()->create())
            ->get(route('payments.index', [
                'tab' => 'invalid',
            ]))
            ->assertNotFound();
    }

    public function test_unavailable_payment_data_is_explicit(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('payments.index'))
            ->assertOk()
            ->assertViewHas('dataAvailable', false)
            ->assertSee('Payment data integration pending')
            ->assertSee('No payment data available.')
            ->assertDontSee('Sample data only');
    }

    public function test_payment_methods_follow_approved_contract(): void
    {
        $this->actingAs(User::factory()->collector()->create())
            ->get(route('payments.index', [
                'tab' => 'record',
            ]))
            ->assertOk()
            ->assertSee('Cash')
            ->assertSee('E-wallet')
            ->assertSee('Bank Transfer')
            ->assertSee('Cash Tendered')
            ->assertSee('Cash Change')
            ->assertSee('Transaction Reference');
    }

    public function test_payment_recording_is_not_yet_available(): void
    {
        $this->actingAs(User::factory()->collector()->create())
            ->post(route('payments.index'))
            ->assertStatus(405);
    }

    public function test_inactive_account_cannot_access_payments(): void
    {
        $this->actingAs(
            User::factory()->collector()->inactive()->create()
        )
            ->get(route('payments.index'))
            ->assertRedirect(route('login'));
    }

    public function test_temporary_password_blocks_payment_access(): void
    {
        $this->actingAs(
            User::factory()->collector()
                ->requiresPasswordChange()
                ->create()
        )
            ->get(route('payments.index'))
            ->assertRedirect(route('password.change.required'));
    }
}
