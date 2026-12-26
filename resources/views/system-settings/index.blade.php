<x-app-layout>
    @php
        $payment = $settings->get('payment_allowance_days');
        $groups = [
            'General Information' => [
                'application_name' => 'Application name',
                'currency' => 'Currency',
                'timezone' => 'Time zone',
            ],
            'Water Operations' => [
                'consumption_unit' => 'Consumption unit',
                'abnormal_consumption_multiplier' => 'Abnormal consumption multiplier',
                'abnormal_consumption_periods' => 'Historical periods',
            ],
        ];
    @endphp

    <div class="space-y-5">
        <header>
            <h1 class="text-xl font-bold tracking-tight text-slate-900">System Settings</h1>
            <p class="mt-1 text-xs text-slate-500">Review water service settings and set the payment period for new bills.</p>
        </header>

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-5">
                <div>
                    <h2 class="text-sm font-bold text-slate-800">Payment Configuration</h2>
                    <p class="mt-1 text-xs text-slate-600">Changes apply only to newly issued bills. Existing due dates stay the same.</p>
                </div>
                @if ($payment)
                    <span class="rounded-full bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-800">
                        Current allowance · {{ $payment->setting_value }} {{ $payment->setting_value === 1 ? 'day' : 'days' }}
                    </span>
                @endif
            </div>

            @if ($payment?->isEditable())
                <form method="POST" action="{{ route('system-settings.update') }}" class="space-y-4 p-5">
                    @csrf
                    @method('PATCH')
                    @error('setting_key')
                        <p role="alert" class="text-xs text-red-700">{{ $message }}</p>
                    @enderror
                    <div class="grid gap-4 md:grid-cols-3">
                        <div>
                            <label for="days" class="aq-label mb-2 block text-xs">Payment allowance (calendar days)</label>
                            <input id="days" type="number" name="setting_value" min="1" step="1" required
                                   value="{{ is_scalar(old('setting_value', $payment->setting_value)) ? old('setting_value', $payment->setting_value) : '' }}"
                                   class="aq-input w-full text-xs">
                            @error('setting_value')
                                <p role="alert" class="mt-1 text-xs text-red-700">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="md:col-span-2">
                            <label for="reason" class="aq-label mb-2 block text-xs">Reason for change (optional)</label>
                            <input id="reason" name="reason" type="text" class="aq-input w-full text-xs"
                                   placeholder="Recorded in the audit log when the value changes"
                                   value="{{ is_string(old('reason')) ? old('reason') : '' }}">
                            @error('reason')
                                <p role="alert" class="mt-1 text-xs text-red-700">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-4 border-t border-slate-100 pt-4">
                        <p class="text-xs text-slate-500">
                            @if ($payment->updatedBy)
                                Last updated by {{ $payment->updatedBy->name }} ·
                                {{ $payment->updated_at?->timezone('Asia/Manila')->format('M j, Y, g:i A') }} Manila time
                            @else
                                No administrator changes recorded.
                            @endif
                        </p>
                        <button type="submit" class="aq-button-primary text-xs">Save Changes</button>
                    </div>
                </form>
            @else
                <p class="p-5 text-sm text-amber-800">{{ $payment ? 'This setting is read-only.' : 'Payment allowance is unavailable.' }}</p>
            @endif
        </section>

        <div class="grid gap-5 lg:grid-cols-2">
            @foreach ($groups as $title => $fields)
                <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between gap-2 border-b border-slate-100 p-5">
                        <h2 class="text-sm font-bold text-slate-800">{{ $title }}</h2>
                        <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-600">Read-only</span>
                    </div>
                    <dl class="divide-y divide-slate-100 px-5">
                        @foreach ($fields as $key => $label)
                            @php
                                $item = $settings->get($key);
                                $value = $item?->setting_value;
                            @endphp
                            <div class="flex flex-wrap items-start justify-between gap-3 py-4">
                                <dt class="min-w-0 flex-1 text-xs font-semibold text-slate-800">
                                    {{ $label }}
                                    <span class="mt-1 block font-normal leading-5 text-slate-500">{{ $item?->description }}</span>
                                </dt>
                                <dd class="text-sm font-semibold text-slate-900">
                                    {{ $key === 'consumption_unit' && $value === 'm3' ? 'm³' : ($value ?? 'Unavailable') }}
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                </section>
            @endforeach
        </div>
    </div>
</x-app-layout>
