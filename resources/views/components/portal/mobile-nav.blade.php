<div
    x-show="mobileNavOpen"
    x-cloak
    id="portal-mobile-nav"
    class="fixed inset-0 z-50 lg:hidden print:hidden"
    role="dialog"
    aria-modal="true"
    aria-label="Portal navigation"
    x-on:keydown.escape.window="closeMobileNav()"
>
    <div x-show="mobileNavOpen" x-transition.opacity class="fixed inset-0 bg-black/40" aria-hidden="true" x-on:click="closeMobileNav()"></div>

    <aside
        x-ref="mobileNavPanel"
        x-show="mobileNavOpen"
        x-on:keydown.tab="trapMobileNavFocus($event)"
        x-transition:enter="transition ease-surface-enter duration-200"
        x-transition:enter-start="-translate-x-full"
        x-transition:enter-end="translate-x-0"
        x-transition:leave="transition ease-surface-exit duration-150"
        x-transition:leave-start="translate-x-0"
        x-transition:leave-end="-translate-x-full"
        class="fixed inset-y-0 left-0 z-50 flex w-72 max-w-[85vw] flex-col justify-between overflow-y-auto bg-surface-container-lowest shadow-overlay"
    >
        <div class="flex flex-col gap-6 p-4">
            <div class="flex items-center justify-between gap-2">
                <x-portal.brand />
                <x-ui.icon-button icon="close" label="Close navigation" variant="ghost" x-ref="mobileNavClose" x-on:click="closeMobileNav()" />
            </div>

            <div x-on:click="closeMobileNav()">
                <x-portal.nav-links :unread-notifications="$notificationUnreadCount ?? 0" />
            </div>
        </div>

        <x-portal.nav-utility :close-on-navigate="true" />
    </aside>
</div>
