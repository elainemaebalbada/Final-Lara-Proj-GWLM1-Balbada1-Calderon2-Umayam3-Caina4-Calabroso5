@props(['href'])

<a href="{{ $href }}" {{ $attributes->merge(['class' => 'aq-button-secondary aq-detail-back no-print']) }}>
    <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6" />
    </svg>
    {{ $slot }}
</a>
