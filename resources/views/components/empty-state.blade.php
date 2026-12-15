@props([
    'title' => 'No records found',
    'description' => 'There are no records to display.',
])

<div {{ $attributes->merge([
    'class' => 'px-6 py-12 text-center'
]) }}>
    <div class="mx-auto flex h-14 w-14 items-center justify-center
                rounded-full bg-aquora-50 text-aquora-700">

        <svg class="h-7 w-7"
             viewBox="0 0 24 24"
             fill="none"
             stroke="currentColor"
             stroke-width="1.5"
             aria-hidden="true">
            <rect x="4" y="3" width="16" height="18" rx="2"/>
            <path d="M8 8h8M8 12h8M8 16h5"/>
        </svg>
    </div>

    <h3 class="mt-4 text-base font-semibold text-slate-900">
        {{ $title }}
    </h3>

    <p class="mx-auto mt-2 max-w-md text-sm text-slate-500">
        {{ $description }}
    </p>

    @if ($slot->isNotEmpty())
        <div class="mt-5">
            {{ $slot }}
        </div>
    @endif
</div>
