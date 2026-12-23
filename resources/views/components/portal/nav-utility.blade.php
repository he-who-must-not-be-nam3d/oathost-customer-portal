@props(['closeOnNavigate' => false])

@php
    $utilityItems = \App\Support\PortalNavigation::utility();
@endphp

<div {{ $attributes->merge(['class' => 'flex flex-col gap-1 border-t border-outline-variant p-4']) }}>
    @foreach ($utilityItems as $item)
        <a
            href="{{ $item['url'] }}"
            @if ($closeOnNavigate) x-on:click="closeMobileNav()" @endif
            @if ($item['active']) aria-current="page" @endif
            @class([
                'flex min-h-10 items-center gap-3 rounded px-3 py-2 font-label text-label-lg transition-colors duration-100 ease-state motion-reduce:transition-none max-lg:min-h-11',
                'bg-surface-variant text-primary' => $item['active'],
                'text-on-surface hover:bg-surface-container-low' => ! $item['active'],
            ])
        >
            <x-ui.icon :name="$item['icon']" :size="20" class="{{ $item['active'] ? '' : 'text-on-surface-variant' }}" />
            <span>{{ $item['label'] }}</span>
        </a>
    @endforeach

    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="flex min-h-10 w-full items-center gap-3 rounded px-3 py-2 text-left font-label text-label-lg text-error transition-colors duration-100 ease-state hover:bg-error-container focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary motion-reduce:transition-none max-lg:min-h-11">
            <x-ui.icon name="logout" :size="20" />
            <span>Logout</span>
        </button>
    </form>
</div>
