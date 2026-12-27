@push('styles')
    <style>
        @media print {
            @page {
                size: A4;
                margin: 12mm;
            }

            html,
            body {
                background: white !important;
                min-height: 0 !important;
            }

            .min-h-screen {
                min-height: 0 !important;
            }

            #main-content {
                max-width: none !important;
                padding: 0 !important;
                background: white !important;
            }

            .aq-receipt-paper {
                width: 100% !important;
                max-width: 145mm !important;
                margin: 0 auto !important;
                box-shadow: none !important;
                border-radius: 0 !important;
                print-color-adjust: exact;
                -webkit-print-color-adjust: exact;
            }

            .aq-receipt-paper tr,
            .aq-receipt-paper footer {
                break-inside: avoid;
            }
        }
    </style>
@endpush

@php
    /*
     * Demonstration data for visual review only.
     *
     * This array is not a payment or receipt record.
     * It must never be persisted or used for financial calculations.
     */
    $previewDocument = [
        'receipt_number' => 'AQ-RCT-YYYYMM-NNNNN',
        'payment_number' => 'AQ-PAY-YYYYMM-NNNNN',
        'payer_name' => 'Sample Concessionaire',
        'meter_number' => 'DEMO-001',
        'issued_at' => 'Dec 28, 2026 · 9:00 AM',
        'amount' => '₱450.00',
        'method' => 'CASH',
        'method_label' => 'Cash',
        'cash_tender' => '₱500.00',
        'cash_change' => '₱50.00',
        'issued_by' => 'Sample Collector',
        'issuer_designation' => 'Collector',

        'allocations' => [
            [
                'bill_number' => 'AQ-BIL-YYYYMM-NNNNN',
                'period' => 'December 2026',
                'amount' => '₱450.00',
            ],
        ],
    ];
@endphp

<div class="w-full max-w-none space-y-4">

    {{-- Preview controls --}}
    <div class="no-print flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">

        <div>
            <h1 class="aq-page-title">
                Receipt Design Preview
            </h1>

            <p class="aq-page-description">
                Review the proposed printable payment receipt.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">

            <a
                href="{{ route('payments.index', ['tab' => 'receipts']) }}"
                class="aq-button-secondary !px-3 !py-2 !text-xs"
            >
                Back to Receipts
            </a>

            <button
                type="button"
                @click="window.print()"
                class="aq-button-primary !px-3 !py-2 !text-xs"
            >
                <svg
                    class="h-4 w-4"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8"
                    aria-hidden="true"
                >
                    <path d="M6 9V3h12v6"/>
                    <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>
                    <rect x="6" y="14" width="12" height="7"/>
                </svg>

                Print Preview
            </button>

        </div>

    </div>

    <div class="no-print rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-800"
         role="status">

        This is a design preview containing illustrative information.
        No payment or receipt has been recorded.

    </div>

    <x-receipt-document
        :document="$previewDocument"
        :preview="true"
    />

</div>
