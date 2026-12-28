<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Concessionaire;
use App\Models\ConcessionaireClassification;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\ServiceConnection;
use App\Models\User;
use App\Models\WaterRate;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class FinancialPersistenceIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $treasurer;
    private User $collector;
    private ServiceConnection $connection;
    private ConcessionaireClassification $classification;
    private WaterRate $tariff;
    private CarbonImmutable $time;

    protected function setUp(): void
    {
        parent::setUp();

        $this->time = CarbonImmutable::parse('2026-06-20 03:00:00', 'UTC');
        $this->admin = User::factory()->admin()->create();
        $this->treasurer = User::factory()->treasurer()->create();
        $this->collector = User::factory()->collector()->create();
        $this->classification = ConcessionaireClassification::create([
            'code' => 'RES', 'name' => 'Residential', 'status' => 'ACTIVE',
            'created_by' => $this->admin->id,
        ]);
        $this->tariff = WaterRate::create([
            'classification_id' => $this->classification->id, 'name' => 'Sample Tariff',
            'version' => 1, 'effective_from' => '2026-01-01', 'status' => 'ACTIVE',
            'created_by' => $this->admin->id,
            'activated_by' => $this->admin->id, 'activated_at' => $this->time->subMonths(5),
        ]);
        $this->connection = ServiceConnection::create([
            'connection_number' => 'SC-00012345', 'service_address' => 'Fictional Street',
            'barangay' => 'Sample', 'connection_date' => '2026-01-01',
            'status' => 'ACTIVE', 'registered_by' => $this->admin->id,
            'current_ownership_version' => 1,
        ]);
        Concessionaire::create([
            'meter_number' => '00012345', 'service_connection_id' => $this->connection->id,
            'classification_id' => $this->classification->id, 'first_name' => 'Sample',
            'last_name' => 'Customer', 'installation_date' => '2026-01-01',
            'initial_reading' => '0.000', 'status' => 'ACTIVE', 'registered_by' => $this->admin->id,
        ]);
    }

    private function bill(int $sequence = 1): Bill
    {
        return Bill::create([
            'number' => sprintf('AQ-BIL-202606-%05d', $sequence),
            'service_connection_id' => $this->connection->id, 'meter_number' => '00012345',
            'classification_id' => $this->classification->id, 'water_rate_id' => $this->tariff->id,
            'ownership_version' => 1, 'billing_period' => '2026-06-01', 'bill_type' => 'REGULAR',
            'owner_snapshot' => ['full_name' => 'Sample Customer'],
            'address_snapshot' => ['service_address' => 'Fictional Street'],
            'classification_snapshot' => ['code' => 'RES'], 'tariff_snapshot' => ['version' => 1],
            'reading_breakdown' => [], 'presentation_snapshot' => ['total_amount' => '150.00'],
            'consumption' => '10.000', 'unrounded_amount' => '150.0000000',
            'rounding_adjustment' => '0.0000000', 'total_amount' => '150.00',
            'issue_status' => Bill::STATUS_ISSUED, 'issued_at' => $this->time->subDays(10),
            'due_date' => '2026-06-25', 'issued_by' => $this->treasurer->id,
            'generated_by' => $this->treasurer->id,
        ]);
    }

    private function payment(int $sequence = 1, array $overrides = []): Payment
    {
        return Payment::create([
            'number' => sprintf('AQ-PAY-202606-%05d', $sequence),
            'service_connection_id' => $this->connection->id, 'meter_number' => '00012345',
            'ownership_version' => 1, 'payer_snapshot' => ['full_name' => 'Sample Customer'],
            'amount' => '150.00', 'method' => Payment::METHOD_CASH,
            'cash_tender' => '200.00', 'cash_change' => '50.00',
            'received_by' => $this->collector->id, 'received_at' => $this->time,
            ...$overrides,
        ]);
    }

    private function allocation(Payment $payment, Bill $bill, int $order = 1, string $amount = '150.00'): PaymentAllocation
    {
        return $payment->allocations()->create([
            'bill_id' => $bill->id, 'amount' => $amount, 'allocation_order' => $order,
        ]);
    }

    public function test_payment_numbers_are_unique(): void
    {
        $this->payment();
        $this->expectException(QueryException::class);
        DB::transaction(fn () => $this->payment());
    }

    public function test_noncash_reference_combination_is_unique(): void
    {
        $noncash = [
            'method' => Payment::METHOD_EWALLET, 'payment_provider' => 'DEMO',
            'external_reference' => 'TEST-12345', 'cash_tender' => null, 'cash_change' => null,
        ];
        $this->payment(1, $noncash);
        $this->expectException(QueryException::class);
        DB::transaction(fn () => $this->payment(2, $noncash));
    }

    public function test_two_cash_payments_can_have_null_references(): void
    {
        $first = $this->payment();
        $second = $this->payment(2);
        $this->assertNull($first->external_reference);
        $this->assertNull($second->external_reference);
        $this->assertDatabaseCount('payments', 2);
    }

    public function test_allocation_bill_is_unique_within_payment(): void
    {
        $payment = $this->payment();
        $bill = $this->bill();
        $this->allocation($payment, $bill);
        $this->expectException(QueryException::class);
        DB::transaction(fn () => $this->allocation($payment, $bill, 2));
    }

    public function test_allocation_order_is_unique_within_payment(): void
    {
        $payment = $this->payment();
        $this->allocation($payment, $this->bill());
        $otherBill = $this->bill(2);
        $this->expectException(QueryException::class);
        DB::transaction(fn () => $this->allocation($payment, $otherBill));
    }

    public function test_allocation_restricts_deletion_even_through_query_builder(): void
    {
        $payment = $this->payment();
        $this->allocation($payment, $this->bill());
        $this->expectException(QueryException::class);
        DB::transaction(fn () => DB::table('payments')->where('id', $payment->id)->delete());
    }

    public function test_payment_amount_is_immutable(): void
    {
        $payment = $this->payment();
        $this->expectException(LogicException::class);
        $payment->update(['amount' => '149.00']);
    }

    public function test_payment_cannot_be_deleted_through_model(): void
    {
        $this->expectException(LogicException::class);
        $this->payment()->delete();
    }
}
