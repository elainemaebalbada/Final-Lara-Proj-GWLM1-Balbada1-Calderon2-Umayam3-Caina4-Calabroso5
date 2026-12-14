@props([
    'label',
    'value' => null,
    'description' => null,
])

<div {{ $attributes->merge(['class' => 'aq-card p-5']) }}>
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="text-sm font-medium text-slate-500">
                {{ $label }}
            </p>

            <p class="mt-3 break-words text-2xl font-bold
                      tracking-tight text-aquora-900">
                {{ $value ?? 'Not available' }}
            </p>
        </div>

        @isset($icon)
            <div class="flex h-10 w-10 shrink-0 items-center
                        justify-center rounded-lg bg-aquora-50
                        text-aquora-700">
                {{ $icon }}
            </div>
        @endisset
    </div>

    @if ($description)
        <p class="mt-3 text-xs leading-relaxed text-slate-500">
            {{ $description }}
        </p>
    @endif
</div>
