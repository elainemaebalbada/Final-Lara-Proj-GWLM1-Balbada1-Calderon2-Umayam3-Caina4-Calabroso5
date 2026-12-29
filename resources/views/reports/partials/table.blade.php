@php
    // Display formatting only: CSV and the exact report values stay in the report service.
    $financialMoneyColumns = ['amount','gross','refunds','net','original_amount','debit_adjustments','credit_adjustments','adjusted_payable','effective_settlement','outstanding_balance','expected_amount','declared_amount','verified_amount','variance'];
    $financialChannel = fn ($value) => match ($value) {
        'CASH' => 'Cash', 'EWALLET' => 'E-wallet', 'BANK_TRANSFER' => 'Bank Transfer', default => $value,
    };
    $financialStatusColumns = ['status','reconciliation_status'];
@endphp
<section class="aq-card aq-financial-section overflow-hidden">
    <h2 class="aq-financial-heading">{{ $heading }}</h2>
    <div class="aq-financial-table-wrap overflow-x-auto">
        <table class="aq-table aq-financial-table w-full">
            <thead><tr>
                @foreach ($columns as $key=>$label)
                    <th scope="col" @class(['aq-financial-number'=>in_array($key,$financialMoneyColumns,true)])>@if (str_ends_with($label, ' (m³)')){{ substr($label, 0, -strlen(' (m³)')) }} (<span class="normal-case">m³</span>)@else{{ $label }}@endif</th>
                @endforeach
            </tr></thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr>
                        @foreach ($columns as $key=>$label)
                            @php $value = $row[$key] ?? null; @endphp
                            <td @class(['aq-financial-number'=>in_array($key,$financialMoneyColumns,true)])>
                                @if ($value === null)
                                    —
                                @elseif (in_array($key,$financialStatusColumns,true))
                                    <x-status-badge :status="$value" :data-status="$value" />
                                @elseif (in_array($key,$financialMoneyColumns,true))
                                    ₱{{ $value }}
                                @elseif (in_array($key,['payment_method','channel'],true))
                                    {{ $financialChannel($value) }}
                                @elseif (in_array($key,['event_type','type'],true))
                                    {{ \Illuminate\Support\Str::headline(strtolower($value)) }}
                                @else
                                    {{ $value }}
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ count($columns) }}" class="text-center py-6 text-slate-500">No records match your filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
