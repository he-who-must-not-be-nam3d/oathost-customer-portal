@props(['title' => null])
@php
    $unread = (int) ($notificationUnreadCount ?? 0);
@endphp

<header class="sticky top-0 z-40 flex h-16 shrink-0 items-center justify-between gap-4 border-b border-outline-variant bg-surface-container-lowest px-4 sm:px-6 print:hidden">
    <div class="flex min-w-0 items-center gap-2">
        @auth
            <button
                type="button"
                x-on:click="openMobileNav()"
                x-ref="mobileNavTrigger"
                x-bind:aria-expanded="mobileNavOpen.toString()"
                aria-expanded="false"
                aria-label="Open navigation"
                aria-controls="portal-mobile-nav"
                class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded border border-outline-variant text-on-surface-variant transition-colors duration-100 ease-state hover:bg-surface-container-low hover:text-on-surface focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary lg:hidden"
            >
                <x-ui.icon name="menu" :size="20" />
            </button>
        @endauth

        <nav aria-label="Breadcrumb" class="hidden min-w-0 items-center gap-2 text-body-sm text-on-surface-variant sm:flex">
            <span>Portal</span>
            <x-ui.icon name="chevron_right" :size="16" />
            @if ($title)
                <span class="truncate font-label text-title-sm text-on-surface">{{ $title }}</span>
            @endif
        </nav>

        @if ($title)
            <span class="truncate font-label text-title-sm text-on-surface sm:hidden">{{ $title }}</span>
        @endif
    </div>

    <div class="flex items-center gap-2 sm:gap-3">
        <x-portal.theme-toggle />

        @auth
            <a
                href="{{ route('notifications.index') }}"
                class="relative inline-flex h-11 w-11 items-center justify-center rounded border border-outline-variant bg-surface-container-lowest text-on-surface-variant transition-colors duration-100 ease-state hover:bg-surface-container-low hover:text-on-surface focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                aria-label="{{ $unread > 0 ? $unread.' unread notifications' : 'Notifications' }}"
            >
                <x-ui.icon name="notifications" :size="20" />
                @if ($unread > 0)
                    <span aria-hidden="true" class="absolute -right-1 -top-1 inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-primary px-1 font-label text-label-sm tabular-nums text-on-primary">{{ min($unread, 99) }}</span>
                @endif
            </a>

            <x-portal.user-menu />
        @else
            <x-ui.button href="{{ route('cart.index') }}" variant="secondary" size="sm" icon="add_shopping_cart">Cart</x-ui.button>
            <x-ui.button href="{{ route('login') }}" size="sm">Sign in</x-ui.button>
        @endauth
    </div>
</header>
