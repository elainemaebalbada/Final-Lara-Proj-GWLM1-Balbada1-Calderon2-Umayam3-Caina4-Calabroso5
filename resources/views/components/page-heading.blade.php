@props([
    'title',
    'description' => null,
])

<div {{ $attributes->merge([
    'class' => 'flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between'
]) }}>
    <div>
        <h1 class="aq-page-title">{{ $title }}</h1>

        @if ($description)
            <p class="aq-page-description">{{ $description }}</p>
        @endif
    </div>

    @isset($actions)
        <div class="flex flex-wrap items-center gap-2 no-print">
            {{ $actions }}
        </div>
    @endisset
</div>
