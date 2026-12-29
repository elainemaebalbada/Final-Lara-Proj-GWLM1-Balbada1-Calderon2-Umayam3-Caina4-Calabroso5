@php
    $money = fn ($v) => $v === null ? '—' : '₱'.$v;
    $tiles = match ($activeTab) {
        'collections' => ['Gross Collections'=>$money($result['totals']['gross']), 'Completed Refunds'=>$money($result['totals']['refunds']), 'Net Collections'=>$money($result['totals']['net'])],
        'billing' => ['Net Billed'=>$money($result['totals']['adjusted_payable']), 'Applied Payments (capped)'=>$money($result['totals']['capped_settlement']), 'Collection Efficiency'=>$result['collection_efficiency'] === null ? '—' : $result['collection_efficiency'].'%'],
        'aging' => ['Outstanding Balance'=>$money($result['total_outstanding']), 'Overdue Balance'=>$money($result['overdue_balance']), 'Outstanding Bills'=>$result['bill_count']],
        'reconciliation' => ['Gross Collections'=>$money($result['totals']['gross_collections']), 'Reconciled Collections'=>$money($result['totals']['reconciled_collections']), 'Pending Reconciliation'=>$money($result['totals']['pending_reconciliation'])],
        'financial_activity' => ['Financial correction events'=>count($result['rows'])],
    };
@endphp
<div class="grid gap-3 sm:grid-cols-3">
    @foreach ($tiles as $label=>$value)
        <div class="aq-card p-4"><p class="text-sm text-slate-600">{{ $label }}</p><p class="text-2xl font-semibold tabular-nums">{{ $value }}</p></div>
    @endforeach
</div>
@if ($activeTab === 'collections')
    <p class="text-sm text-slate-600">Gross includes valid receipts at the cutoff; refunds use their actual disbursement date. Reversals are separately reflected in period activity.</p>
    @include('reports.partials.table', ['heading'=>'Collection Summary by '.['daily'=>'Day','monthly'=>'Month','annual'=>'Year'][$group], 'columns'=>['period'=>'Period','gross'=>'Gross Collections','refunds'=>'Refunds','net'=>'Net Collections'], 'rows'=>collect($result[$group])->map(fn($row,$period)=>['period'=>$period]+$row)])
    @include('reports.partials.table', ['heading'=>'Period Activity Totals', 'columns'=>['measure'=>'Measure','amount'=>'Amount'], 'rows'=>[['measure'=>'Posted receipts','amount'=>$result['totals']['posted_receipts']],['measure'=>'Reversals executed','amount'=>$result['totals']['reversals_executed']],['measure'=>'Net period activity','amount'=>$result['totals']['net_period_activity']]]])
    @include('reports.partials.table', ['heading'=>'Gross by Channel', 'columns'=>['channel'=>'Channel','amount'=>'Gross'], 'rows'=>collect($result['gross_by_method'])->map(fn($amount,$channel)=>['channel'=>$channel,'amount'=>$amount])])
    @include('reports.partials.table', ['heading'=>'Collection Activity', 'columns'=>['report_date'=>'Date','number'=>'Number','event_type'=>'Event','collector_id'=>'Collector ID','payment_method'=>'Original channel','amount'=>'Amount','status'=>'Status'], 'rows'=>$result['activity']])
@elseif ($activeTab === 'billing')
    <p class="text-sm text-slate-600">Billing periods are represented by the first day of each month. Settlement and efficiency are evaluated at the selected cutoff.</p>
    @include('reports.partials.table', ['heading'=>'Billing Summary','columns'=>['measure'=>'Measure','amount'=>'Amount'], 'rows'=>collect($result['totals'])->map(fn($amount,$field)=>['measure'=>str($field)->replace('_',' ')->title(),'amount'=>$amount])])
    @include('reports.partials.table', ['heading'=>'Billing Records','columns'=>['bill_number'=>'Bill number','meter_number'=>'Meter number','owner'=>'Owner','original_amount'=>'Original','debit_adjustments'=>'Debits','credit_adjustments'=>'Credits','adjusted_payable'=>'Net billed','effective_settlement'=>'Settlement','outstanding_balance'=>'Outstanding'], 'rows'=>$result['rows']])
@elseif ($activeTab === 'aging')
    <p class="text-sm text-slate-600">All outstanding effective bills at the cutoff, grouped by their original due dates.</p>
    @include('reports.partials.table', ['heading'=>'Outstanding Balance Aging','columns'=>['bucket'=>'Aging period','count'=>'Bill count','amount'=>'Outstanding Balance'], 'rows'=>collect($result['buckets'])->map(fn($row,$bucket)=>['bucket'=>$bucket]+$row)])
    @include('reports.partials.table', ['heading'=>'Outstanding Bills','columns'=>['bill_number'=>'Bill number','meter_number'=>'Meter number','owner'=>'Owner','due_date'=>'Due date','days_overdue'=>'Days overdue','aging_bucket'=>'Aging bucket','outstanding_balance'=>'Outstanding balance'], 'rows'=>$result['rows']])
@elseif ($activeTab === 'reconciliation')
    @include('reports.partials.table', ['heading'=>'Reconciliation Records','columns'=>['report_date'=>'Date','remittance_number'=>'Remittance','collector_id'=>'Collector ID','payment_method'=>'Channel','expected_amount'=>'Expected','declared_amount'=>'Declared','verified_amount'=>'Verified','variance'=>'Variance','status'=>'Status'], 'rows'=>$result['rows']])
    @include('reports.partials.table', ['heading'=>'Discrepancies','columns'=>['remittance_number'=>'Remittance','payment_method'=>'Channel','type'=>'Type','variance'=>'Variance','description'=>'Description','status'=>'Status'], 'rows'=>$result['discrepancies']])
    @include('reports.partials.table', ['heading'=>'Payment Reconciliation Status','columns'=>['report_date'=>'Date','payment_number'=>'Payment number','collector_id'=>'Collector ID','payment_method'=>'Channel','amount'=>'Amount','reconciliation_status'=>'Status'], 'rows'=>$result['payment_rows']])
@else
    @include('reports.partials.table', ['heading'=>'Financial Correction Activity','columns'=>['report_date'=>'Date','event_type'=>'Event','number'=>'Number','amount'=>'Amount','bill_number'=>'Bill number','correction_request_id'=>'Correction request ID'], 'rows'=>$result['rows']])
@endif
