@props(['filled' => true, 'dynamic' => false])

@php
    $stateClasses = $dynamic
        ? ''
        : ($filled
            ? 'border border-amber-100/70 bg-linear-to-br from-amber-200 via-amber-400 to-yellow-500 text-amber-950 shadow-md shadow-black/15'
            : 'border border-white/15 bg-white/10 text-white/40');
@endphp

<span {{ $attributes->merge(['class' => "relative inline-flex aspect-square shrink-0 items-center justify-center overflow-hidden rounded-full {$stateClasses}"]) }} aria-hidden="true">
    <svg viewBox="0 0 48 48" class="absolute inset-0 h-full w-full" fill="none">
        <circle cx="24" cy="24" r="21" stroke="currentColor" stroke-width="1.5" stroke-dasharray="0.5 3" stroke-linecap="round" />
        <circle cx="24" cy="24" r="17.5" stroke="currentColor" stroke-width="1" opacity="0.7" />
        <circle cx="24" cy="24" r="13.5" stroke="currentColor" stroke-width="0.75" opacity="0.45" />
    </svg>
    <span class="relative z-10 leading-none">{{ $slot }}</span>
</span>
