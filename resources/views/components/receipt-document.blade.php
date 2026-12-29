@props([
    'document',
    'preview' => true,
])

<article class="aq-receipt-paper mx-auto max-w-[560px] overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">

    {{-- Branding --}}
    <header class="border-b border-slate-200 px-4 py-4 text-center">

        <img
            src="{{ asset('images/aquora-logo-dark.png') }}"
            alt="AQUORA"
            class="mx-auto h-9 w-auto max-w-full object-contain"
        >

        <p class="mt-2 text-[11px] text-slate-500">
            Community Water Billing and Management System
        </p>

        <h2 class="mt-4 text-base font-bold uppercase tracking-wide text-aquora-900">
            Payment Acknowledgment Receipt
        </h2>

        <p class="mt-1 text-xs font-medium text-slate-600">
            {{ $document['receipt_number'] }}
        </p>

        @if ($preview)
            <div class="mt-3">
                <span class="inline-flex rounded-full border border-amber-300 bg-amber-50 px-3 py-1 text-[10px] font-semibold text-amber-800">
                    DESIGN PREVIEW · NOT ISSUED
                </span>
            </div>
        @else
            <div class="mt-3">
                <x-status-badge :status="$document['status']" />
            </div>
        @endif

    </header>

    <div class="space-y-3 p-4 sm:p-5">

        {{-- Customer and receipt information --}}
        <dl class="grid grid-cols-1 gap-x-4 gap-y-3 rounded-lg border border-slate-200 bg-slate-50 p-3 sm:grid-cols-2">

            <div>
                <dt class="text-[11px] text-slate-500">
                    Concessionaire
                </dt>

                <dd class="mt-0.5 break-words text-xs font-semibold text-slate-900">
                    {{ $document['payer_name'] }}
                </dd>
            </div>

            <div>
                <dt class="text-[11px] text-slate-500">
                    Meter Number
                </dt>

                <dd class="mt-0.5 break-words text-xs font-semibold text-slate-900">
                    {{ $document['meter_number'] }}
                </dd>
            </div>

            <div>
                <dt class="text-[11px] text-slate-500">
                    Payment Number
                </dt>

                <dd class="mt-0.5 break-words text-xs font-semibold text-slate-900">
                    {{ $document['payment_number'] }}
                </dd>
            </div>

            <div>
                <dt class="text-[11px] text-slate-500">
                    Date Issued
                </dt>

                <dd class="mt-0.5 text-xs font-semibold text-slate-900">
                    {{ $document['issued_at'] }}
                </dd>

                <dd class="text-[10px] text-slate-500">
                    Manila time
                </dd>
            </div>

        </dl>

        {{-- Total payment --}}
        <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-aquora-200 bg-aquora-50 px-4 py-3">

            <p class="text-xs font-medium text-aquora-800">
                Total Amount Paid
            </p>

            <p class="text-xl font-bold tabular-nums text-aquora-900">
                {{ $document['amount'] }}
            </p>

        </div>

        {{-- Bill allocations --}}
        <section>

            <h3 class="mb-2 text-xs font-semibold text-slate-900">
                Payment Allocation
            </h3>

            <div class="overflow-hidden rounded-lg border border-slate-200">

                <table class="w-full table-fixed text-xs">

                    <thead class="bg-[#e2eee8]">

                        <tr>
                            <th
                                scope="col"
                                class="w-[65%] px-3 py-2 text-left font-semibold text-slate-600"
                            >
                                Bill Reference
                            </th>

                            <th
                                scope="col"
                                class="px-3 py-2 text-right font-semibold text-slate-600"
                            >
                                Amount Applied
                            </th>
                        </tr>

                    </thead>

                    <tbody class="divide-y divide-slate-100">

                        @foreach ($document['allocations'] as $allocation)
                            <tr>

                                <td class="break-words px-3 py-2.5">

                                    <p class="font-medium text-slate-800">
                                        {{ $allocation['bill_number'] }}
                                    </p>

                                    @if (!empty($allocation['period']))
                                        <p class="mt-0.5 text-[10px] text-slate-500">
                                            {{ $allocation['period'] }}
                                        </p>
                                    @endif

                                </td>

                                <td class="px-3 py-2.5 text-right font-medium tabular-nums text-slate-800">
                                    {{ $allocation['amount'] }}
                                </td>

                            </tr>
                        @endforeach

                    </tbody>

                    <tfoot class="border-t border-slate-200 bg-[#e8f4f0]">

                        <tr>
                            <th
                                scope="row"
                                class="px-3 py-2.5 text-left font-semibold"
                            >
                                Total
                            </th>

                            <td class="px-3 py-2.5 text-right font-bold tabular-nums text-slate-900">
                                {{ $document['amount'] }}
                            </td>
                        </tr>

                    </tfoot>

                </table>

            </div>

        </section>

        {{-- Payment method --}}
        <dl class="divide-y divide-slate-100 border-y border-slate-200">

            <div class="flex items-center justify-between gap-3 py-2">

                <dt class="text-xs text-slate-500">
                    Payment Method
                </dt>

                <dd class="text-xs font-semibold text-slate-800">
                    {{ $document['method_label'] }}
                </dd>

            </div>

            @if ($document['method'] === 'CASH')

                <div class="flex items-center justify-between gap-3 py-2">

                    <dt class="text-xs text-slate-500">
                        Cash Tendered
                    </dt>

                    <dd class="text-xs font-medium tabular-nums text-slate-800">
                        {{ $document['cash_tender'] }}
                    </dd>

                </div>

                <div class="flex items-center justify-between gap-3 py-2">

                    <dt class="text-xs text-slate-500">
                        Change
                    </dt>

                    <dd class="text-xs font-medium tabular-nums text-slate-800">
                        {{ $document['cash_change'] }}
                    </dd>

                </div>

            @else

                <div class="flex items-start justify-between gap-3 py-2">

                    <dt class="text-xs text-slate-500">
                        Payment Provider
                    </dt>

                    <dd class="min-w-0 break-words text-right text-xs font-medium text-slate-800">
                        {{ $document['provider'] ?? '—' }}
                    </dd>

                </div>

                <div class="flex items-start justify-between gap-3 py-2">

                    <dt class="text-xs text-slate-500">
                        Transaction Reference
                    </dt>

                    <dd class="min-w-0 break-all text-right text-xs font-medium text-slate-800">
                        {{ $document['external_reference'] ?? '—' }}
                    </dd>

                </div>

            @endif

        </dl>

        {{-- Employee identity --}}
        <div>

            <p class="text-[11px] text-slate-500">
                Issued By
            </p>

            <p class="mt-1 text-xs font-semibold text-slate-900">
                {{ $document['issued_by'] }}
            </p>

            @if (!empty($document['issuer_designation']))
                <p class="mt-0.5 text-[11px] text-slate-500">
                    {{ $document['issuer_designation'] }}
                </p>
            @endif

        </div>

    </div>

    {{-- Receipt footer --}}
    <footer class="border-t border-dashed border-slate-300 px-4 py-3 text-center">

        <p class="text-xs font-semibold text-aquora-800">
            Thank you for your payment.
        </p>

        <p class="mt-1 text-[10px] leading-4 text-slate-500">
            System-generated payment acknowledgment.<br>
            Not a tax invoice.
        </p>

        @if ($preview)
            <p class="mt-2 text-[10px] font-bold text-amber-800">
                SAMPLE ONLY — NOT PROOF OF PAYMENT
            </p>
        @endif

    </footer>

</article>
