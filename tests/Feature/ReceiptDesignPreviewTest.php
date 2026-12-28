<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReceiptDesignPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_financial_roles_can_view_receipt_preview(): void
    {
        foreach (['admin', 'collector', 'treasurer'] as $role) {
            $user = User::factory()->{$role}()->create();

            $this->actingAs($user)
                ->get(route('payments.index', [
                    'tab' => 'receipts',
                    'preview' => 'receipt',
                ]))
                ->assertOk()
                ->assertSee('Receipt Design Preview')
                ->assertSee('Payment Acknowledgment Receipt')
                ->assertSee('Payment Allocation')
                ->assertSee('Cash Tendered')
                ->assertSee('DESIGN PREVIEW')
                ->assertSee('NOT PROOF OF PAYMENT')
                ->assertSee('Not a tax invoice.');
        }
    }

    public function test_meter_reader_cannot_access_receipt_preview(): void
    {
        $reader = User::factory()->meterReader()->create();

        $this->actingAs($reader)
            ->get(route('payments.index', [
                'tab' => 'receipts',
                'preview' => 'receipt',
            ]))
            ->assertForbidden();
    }

    public function test_guest_cannot_access_receipt_preview(): void
    {
        $this->get(route('payments.index', [
            'tab' => 'receipts',
            'preview' => 'receipt',
        ]))
            ->assertRedirect(route('login'));
    }

    public function test_receipt_directory_does_not_contain_sample_records(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('payments.index', [
                'tab' => 'receipts',
            ]))
            ->assertOk()
            ->assertSee('Receipt Directory')
            ->assertSee('Preview Receipt Design')
            ->assertSee('No receipt data available.')
            ->assertDontSee('Sample Concessionaire')
            ->assertDontSee('NOT PROOF OF PAYMENT');
    }
}
