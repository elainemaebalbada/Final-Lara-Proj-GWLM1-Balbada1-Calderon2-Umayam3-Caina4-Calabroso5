@php
    $messages = [
        'success' => 'border-emerald-200 bg-emerald-50 text-emerald-800',
        'error' => 'border-red-200 bg-red-50 text-red-800',
        'warning' => 'border-amber-200 bg-amber-50 text-amber-800',
        'info' => 'border-blue-200 bg-blue-50 text-blue-800',
    ];
@endphp

<div {{ $attributes->merge(['class' => 'space-y-3 no-print']) }}>
    @foreach ($messages as $type => $classes)
        @if (session()->has($type))
            <div x-data="{ visible: true }"
                 x-show="visible"
                 role="{{ $type === 'error' ? 'alert' : 'status' }}"
                 class="flex items-start justify-between gap-4
                        rounded-lg border p-4 text-sm {{ $classes }}">

                <p>{{ session($type) }}</p>

                <button type="button"
                        @click="visible = false"
                        aria-label="Dismiss notification"
                        class="shrink-0 font-semibold">
                    &times;
                </button>
            </div>
        @endif
    @endforeach

    @if ($errors->any())
        <div role="alert"
             class="rounded-lg border border-red-200
                    bg-red-50 p-4 text-sm text-red-800">

            <p class="font-semibold">
                Please correct the following errors:
            </p>

            <ul class="mt-2 list-inside list-disc space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
