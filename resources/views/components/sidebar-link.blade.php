@props([
    'routeName',
    'label',
    'pattern' => null,
])

@php
    $available = \Illuminate\Support\Facades\Route::has($routeName);
    $active = $available && request()->routeIs($pattern ?? $routeName);
@endphp

@if ($available)
    <a href="{{ route($routeName) }}"
       @if ($active) aria-current="page" @endif
       {{ $attributes->class([
           'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm transition-colors',
           'bg-aquora-700 font-semibold text-white' => $active,
           'text-aquora-100 hover:bg-aquora-800 hover:text-white' => !$active,
       ]) }}>

        <span class="flex h-5 w-5 shrink-0 items-center justify-center">
            {{ $slot }}
        </span>

        <span>{{ $label }}</span>
    </a>
@else
    <div aria-disabled="true"
         class="flex cursor-not-allowed items-center gap-3
                rounded-lg px-3 py-2.5 text-sm text-aquora-200/60"
         title="Module under development">

        <span class="flex h-5 w-5 shrink-0 items-center justify-center">
            {{ $slot }}
        </span>

        <span class="flex-1">{{ $label }}</span>

        <span class="text-[10px] uppercase tracking-wide">
            Soon
        </span>
    </div>
@endif
