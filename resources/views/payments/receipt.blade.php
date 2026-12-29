<x-app-layout>
    @push('styles')
    <style>@media print { @page { size: A4; margin: 12mm; } #main-content { padding: 0 !important; max-width: none !important; } .aq-receipt-paper { box-shadow:none !important; max-width:145mm !important; } }</style>
    @endpush
    <div class="space-y-4">
        <div class="no-print flex gap-3 justify-between"><a class="aq-button-secondary" href="{{ route('payments.show',$receipt->payment_id) }}">Back to Payment</a><button type="button" class="aq-button-primary" onclick="window.print()">Print Receipt</button></div>
        @if ($receipt->status === 'VOIDED')<p class="text-center font-bold text-red-700">VOIDED — NOT VALID PROOF OF PAYMENT</p>@endif
        <x-receipt-document :document="$document" :preview="false"/>
    </div>
</x-app-layout>
