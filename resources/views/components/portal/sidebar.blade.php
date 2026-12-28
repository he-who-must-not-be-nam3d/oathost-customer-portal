<aside {{ $attributes->merge(['class' => 'sticky top-0 hidden h-screen w-64 shrink-0 flex-col justify-between border-r border-outline-variant bg-surface-container-lowest lg:flex print:hidden']) }}>
    <div class="flex min-h-0 flex-1 flex-col gap-6 overflow-y-auto p-4">
        <x-portal.brand />
        <x-portal.nav-links :unread-notifications="$notificationUnreadCount ?? 0" />
    </div>

    <x-portal.nav-utility />
</aside>
