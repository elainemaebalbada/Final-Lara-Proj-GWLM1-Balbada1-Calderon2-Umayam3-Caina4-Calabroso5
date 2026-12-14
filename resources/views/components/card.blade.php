@props([
    'title' => null,
    'description' => null,
])

<section {{ $attributes->merge(['class' => 'aq-card']) }}>
    @if ($title || $description)
        <div class="border-b border-slate-100 px-5 py-4">
            @if ($title)
                <h2 class="aq-section-title">{{ $title }}</h2>
            @endif

            @if ($description)
                <p class="mt-1 text-sm text-slate-500">
                    {{ $description }}
                </p>
            @endif
        </div>
    @endif

    <div class="p-5">
        {{ $slot }}
    </div>

    @isset($footer)
        <div class="border-t border-slate-100 px-5 py-4">
            {{ $footer }}
        </div>
    @endisset
</section>
