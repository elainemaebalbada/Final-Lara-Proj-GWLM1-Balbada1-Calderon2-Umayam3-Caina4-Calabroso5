<x-app-layout>
    @push('styles')
        <style>
            .aq-payment-panel {
                container-type: inline-size;
            }

            .aq-payment-grid {
                display: grid;
                grid-template-columns: minmax(0, 1fr);
                align-items: start;
                gap: 12px;
            }

            .aq-payment-grid > div {
                min-width: 0;
            }

            .aq-payment-grid .aq-label {
                margin-bottom: 4px;
                font-size: 12px;
                line-height: 16px;
            }

            .aq-payment-grid .aq-input,
            .aq-payment-grid .aq-button-primary {
                height: 36px;
                min-height: 36px;
                padding-block: 0;
                font-size: 12px;
            }

            .aq-payment-grid .aq-button-primary {
                width: 100%;
                white-space: nowrap;
            }

            @container (min-width: 640px) {
                .aq-payment-grid {
                    grid-template-columns:
                        210px minmax(0, 1fr) auto;
                }

                .aq-payment-submit {
                    margin-top: 20px;
                }
            }

            @container (max-width: 639px) {
                .aq-payment-grid .aq-input,
                .aq-payment-grid .aq-button-primary {
                    height: 44px;
                    min-height: 44px;
                }

                .aq-payment-grid .aq-input {
                    font-size: 16px;
                }

                .aq-payment-grid .aq-button-primary {
                    font-size: 14px;
                }
            }
        </style>
    @endpush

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
            <h1 class="aq-page-title">System Settings</h1>

            <p class="mt-1 text-sm text-slate-500">
                Review water service settings and set the payment period for new bills.
            </p>
        </header>

        {{-- Payment Configuration --}}
        <section class="aq-payment-panel overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">

            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-4 py-3">
                <div>
                    <h2 class="text-base font-semibold text-slate-900">
                        Payment Configuration
                    </h2>

                    <p class="mt-1 text-xs text-slate-500">
                        Changes apply only to newly issued bills. Existing due dates stay the same.
                    </p>
                </div>

                @if ($payment)
                    <span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-medium text-emerald-800">
                        Current allowance · {{ $payment->setting_value }}
                        {{ (int) $payment->setting_value === 1 ? 'day' : 'days' }}
                    </span>
                @endif
            </div>

            @if ($payment?->isEditable())
                <form
                    method="POST"
                    action="{{ route('system-settings.update') }}"
                    class="px-4 py-3"
                >
                    @csrf
                    @method('PATCH')

                    @error('setting_key')
                        <p role="alert" class="mb-2 text-xs text-red-700">
                            {{ $message }}
                        </p>
                    @enderror

                    <div class="aq-payment-grid">

                        <div>
                            <label for="days" class="aq-label">
                                Payment allowance (calendar days)
                            </label>

                            <input
                                id="days"
                                type="number"
                                name="setting_value"
                                min="1"
                                step="1"
                                required
                                value="{{ is_scalar(old('setting_value', $payment->setting_value)) ? old('setting_value', $payment->setting_value) : '' }}"
                                class="aq-input w-full"
                            >

                            @error('setting_value')
                                <p role="alert" class="mt-1 text-xs text-red-700">
                                    {{ $message }}
                                </p>
                            @enderror
                        </div>

                        <div>
                            <label for="reason" class="aq-label">
                                Reason for change (optional)
                            </label>

                            <input
                                id="reason"
                                name="reason"
                                type="text"
                                class="aq-input w-full"
                                placeholder="Recorded in the audit log when the value changes"
                                value="{{ is_string(old('reason')) ? old('reason') : '' }}"
                            >

                            @error('reason')
                                <p role="alert" class="mt-1 text-xs text-red-700">
                                    {{ $message }}
                                </p>
                            @enderror
                        </div>

                        <div class="aq-payment-submit">
                            <button
                                type="submit"
                                class="aq-button-primary"
                            >
                                Save Changes
                            </button>
                        </div>

                    </div>

                    <p class="mt-3 text-xs leading-5 text-slate-500">
                        @if ($payment->updatedBy)
                            Last updated by {{ $payment->updatedBy->name }} ·
                            {{ $payment->updated_at?->timezone('Asia/Manila')->format('M j, Y, g:i A') }}
                            Manila time
                        @else
                            No administrator changes recorded.
                        @endif
                    </p>
                </form>
            @else
                <p class="px-4 py-3 text-sm text-amber-800">
                    {{ $payment ? 'This setting is read-only.' : 'Payment allowance is unavailable.' }}
                </p>
            @endif

        </section>

        {{-- Read-only System Settings --}}
        <div class="grid gap-5 lg:grid-cols-2">
            @foreach ($groups as $title => $fields)
                <section class="rounded-xl border border-slate-200 bg-white shadow-sm">

                    <div class="flex items-center justify-between gap-2 border-b border-slate-100 p-5">
                        <h2 class="text-base font-semibold text-slate-900">
                            {{ $title }}
                        </h2>

                        <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-600">
                            Read-only
                        </span>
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

                                    <span class="mt-1 block font-normal leading-5 text-slate-500">
                                        {{ $item?->description }}
                                    </span>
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
