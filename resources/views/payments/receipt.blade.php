<x-app-layout>
    @include('payments.presentation')
    @push('styles')
    <style>
        @media print {
            @page { size: A4 portrait; margin: 12mm; }
            #main-content, #aquora-shell { width: 100% !important; max-width: none !important; min-height: 0 !important; padding: 0 !important; margin: 0 !important; }
            .min-h-screen { min-height: 0 !important; }
            .aq-receipt-paper { width: 100% !important; max-width: 145mm !important; margin: 0 auto !important; box-shadow: none !important; border-radius: 0 !important; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
            .aq-receipt-paper :is(tr, header, footer) { break-inside: avoid; }
        }
    </style>
    @endpush
    <div class="aq-payment-page aq-payment-detail space-y-4">
        <div class="no-print mx-auto flex max-w-[560px] flex-wrap items-center gap-2 justify-between"><x-detail-back :href="route('payments.show',$receipt->payment_id)">Back to Payment</x-detail-back><button type="button" class="aq-button-primary" onclick="window.print()">Print Receipt</button></div>
        @if ($receipt->status === 'VOIDED')<p class="mx-auto max-w-[560px] rounded-md border border-red-200 bg-red-50 px-3 py-2 text-center text-xs font-bold text-red-700">VOIDED — NOT VALID PROOF OF PAYMENT</p>@endif
        <x-receipt-document :document="$document" :preview="false"/>
    </div>
</x-app-layout>
