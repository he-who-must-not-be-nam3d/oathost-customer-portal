@auth
    @php
        $user = auth()->user();
        $displayName = $user->name ?: trim($user->firstname.' '.$user->lastname);
        $secondary = $user->companyname ?: $user->email;
    @endphp

    <x-ui.dropdown label="Account menu">
        <x-slot:trigger>
            <button
                type="button"
                x-on:click="open = ! open"
                x-bind:aria-expanded="open"
                aria-expanded="false"
                aria-haspopup="menu"
                aria-label="Account menu for {{ $displayName }}"
                class="flex min-h-11 items-center gap-2.5 rounded py-1 pl-2 pr-2.5 transition-colors duration-100 ease-state hover:bg-surface-container-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary sm:border sm:border-transparent sm:hover:border-outline-variant"
            >
                <x-ui.avatar :name="$displayName" size="md" />
                <span class="hidden flex-col text-left sm:flex">
                    <span class="font-label text-title-sm text-on-surface">{{ $displayName }}</span>
                    @if ($secondary)
                        <span class="font-label text-label-sm text-on-surface-variant">{{ $secondary }}</span>
                    @endif
                </span>
                <x-ui.icon name="expand_more" :size="18" class="hidden text-on-surface-variant sm:block" />
            </button>
        </x-slot:trigger>

        <div class="border-b border-outline-variant px-3 py-2">
            <p class="truncate font-label text-title-sm text-on-surface">{{ $displayName }}</p>
            @if ($user->email)
                <p class="truncate text-body-sm text-on-surface-variant">{{ $user->email }}</p>
            @endif
        </div>

        <div class="py-1">
            <a href="{{ route('account.profile') }}" role="menuitem" class="flex items-center gap-2.5 rounded px-3 py-2 font-label text-label-md text-on-surface hover:bg-surface-container-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary">
                <x-ui.icon name="settings" :size="18" class="text-on-surface-variant" />
                Account settings
            </a>
            <a href="{{ route('account.security') }}" role="menuitem" class="flex items-center gap-2.5 rounded px-3 py-2 font-label text-label-md text-on-surface hover:bg-surface-container-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary">
                <x-ui.icon name="shield" :size="18" class="text-on-surface-variant" />
                Security
            </a>
            <a href="{{ route('notifications.preferences') }}" role="menuitem" class="flex items-center gap-2.5 rounded px-3 py-2 font-label text-label-md text-on-surface hover:bg-surface-container-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary">
                <x-ui.icon name="tune" :size="18" class="text-on-surface-variant" />
                Notification preferences
            </a>
        </div>

        <div class="border-t border-outline-variant pt-1">
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" role="menuitem" class="flex w-full items-center gap-2.5 rounded px-3 py-2 font-label text-label-md text-error hover:bg-error-container focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary">
                    <x-ui.icon name="logout" :size="18" />
                    Sign out
                </button>
            </form>
        </div>
    </x-ui.dropdown>
@endauth
