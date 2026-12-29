@props([
    'title' => null,
    'description' => null,
])

<section {{ $attributes->merge(['class' => 'aq-card']) }}>
    @if ($title || $description)
        <div class="border-b border-slate-100 px-4 py-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0">
                    @if ($title)
                        <h2 class="text-base font-semibold text-slate-900">
                            {{ $title }}
                        </h2>
                    @endif

                    @if ($description)
                        <p class="mt-1 text-xs text-slate-500">
                            {{ $description }}
                        </p>
                    @endif
                </div>

                @isset($headerActions)
                    <div class="shrink-0">
                        {{ $headerActions }}
                    </div>
                @endisset
            </div>
        </div>
    @endif

    <div class="p-4">
        {{ $slot }}
    </div>

    @isset($footer)
        <div class="border-t border-slate-100 px-4 py-3">
            {{ $footer }}
        </div>
    @endisset
</section>