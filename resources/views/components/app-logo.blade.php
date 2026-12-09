@props([
    'sidebar' => false,
])

@php
    $brandName = 'TRACK | ' . (auth()->user()?->company?->name ?? 'Company');
@endphp

@if($sidebar)
    <flux:sidebar.brand :name="$brandName" {{ $attributes }}>
        <x-slot name="logo">
            <img
                src="{{ asset('Track_fav.png') }}"
                alt="TRACK Logo"
                class="size-8 rounded-md object-contain"
            />
        </x-slot>
    </flux:sidebar.brand>
@else
    <flux:brand :name="$brandName" {{ $attributes }}>
        <x-slot name="logo">
            <img
                src="{{ asset('Track_fav.png') }}"
                alt="TRACK Logo"
                class="size-8 rounded-md object-contain"
            />
        </x-slot>
    </flux:brand>
@endif
