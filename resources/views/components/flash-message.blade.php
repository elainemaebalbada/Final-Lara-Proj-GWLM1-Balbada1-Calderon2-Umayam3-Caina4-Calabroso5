@php
    $messages = [
        'success' => 'border-emerald-200 bg-emerald-50 text-emerald-800',
        'error' => 'border-red-200 bg-red-50 text-red-800',
        'warning' => 'border-amber-200 bg-amber-50 text-amber-800',
        'info' => 'border-blue-200 bg-blue-50 text-blue-800',
    ];
@endphp

<div {{ $attributes->merge(['class' => 'flex flex-col no-print']) }}>
    @foreach ($messages as $type => $classes)
        @if (session()->has($type))
            <div x-data="{ visible: true }"
                 x-show="visible"
                 role="{{ $type === 'error' ? 'alert' : 'status' }}"
                 class="mb-3 flex items-center justify-between gap-3
                        rounded-lg border px-3 py-2.5
                        text-xs leading-5 {{ $classes }}">

                <p class="min-w-0">
                    {{ session($type) }}
                </p>

                <button type="button"
                        @click="visible = false"
                        aria-label="Dismiss notification"
                        class="shrink-0 rounded px-1 text-xs
                               font-semibold leading-none
                               opacity-70 transition hover:opacity-100">
                    &times;
                </button>
            </div>
        @endif
    @endforeach

    @if ($errors->any())
        <div role="alert"
             class="mb-3 rounded-lg border border-red-200
                    bg-red-50 px-3 py-2.5
                    text-xs leading-5 text-red-800">

            <p class="font-semibold">
                Please correct the following errors:
            </p>

            <ul class="mt-1 list-inside list-disc space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
