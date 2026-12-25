<div
    x-data="{
        theme: document.documentElement.dataset.theme || 'system',
        setTheme(theme) {
            this.theme = theme;
            document.documentElement.dataset.theme = theme;

            try {
                window.localStorage.setItem('oathost.theme', theme);
            } catch (error) {}
        },
    }"
>
    <x-ui.dropdown label="Color theme" width="w-44">
        <x-slot:trigger>
            <button
                type="button"
                x-ref="themeTrigger"
                x-on:click="open = ! open"
                x-bind:aria-expanded="open"
                x-bind:aria-label="'Color theme: ' + theme"
                aria-expanded="false"
                aria-haspopup="menu"
                aria-label="Change color theme"
                title="Color theme"
                class="relative inline-flex h-11 w-11 items-center justify-center rounded border border-outline-variant bg-surface-container-lowest text-on-surface-variant transition-colors duration-100 ease-state hover:bg-surface-container-low hover:text-on-surface focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
            >
                <x-ui.icon name="light_mode" :size="20" x-show="theme === 'light'" x-cloak />
                <x-ui.icon name="dark_mode" :size="20" x-show="theme === 'dark'" x-cloak />
                <x-ui.icon name="computer" :size="20" x-show="theme === 'system'" x-cloak />
            </button>
        </x-slot:trigger>

        <button
            type="button"
            role="menuitemradio"
            x-on:click="setTheme('light'); open = false; $nextTick(() => $refs.themeTrigger.focus())"
            x-bind:aria-checked="theme === 'light' ? 'true' : 'false'"
            x-bind:class="theme === 'light' ? 'bg-surface-container-high' : ''"
            aria-checked="false"
            class="flex w-full items-center gap-2.5 rounded px-3 py-2 font-label text-label-md text-on-surface hover:bg-surface-container-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
        >
            <x-ui.icon name="light_mode" :size="18" class="text-on-surface-variant" />
            <span class="flex-1 text-left">Light</span>
            <x-ui.icon name="check" :size="18" class="text-primary" x-show="theme === 'light'" x-cloak />
        </button>

        <button
            type="button"
            role="menuitemradio"
            x-on:click="setTheme('dark'); open = false; $nextTick(() => $refs.themeTrigger.focus())"
            x-bind:aria-checked="theme === 'dark' ? 'true' : 'false'"
            x-bind:class="theme === 'dark' ? 'bg-surface-container-high' : ''"
            aria-checked="false"
            class="flex w-full items-center gap-2.5 rounded px-3 py-2 font-label text-label-md text-on-surface hover:bg-surface-container-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
        >
            <x-ui.icon name="dark_mode" :size="18" class="text-on-surface-variant" />
            <span class="flex-1 text-left">Dark</span>
            <x-ui.icon name="check" :size="18" class="text-primary" x-show="theme === 'dark'" x-cloak />
        </button>

        <button
            type="button"
            role="menuitemradio"
            x-on:click="setTheme('system'); open = false; $nextTick(() => $refs.themeTrigger.focus())"
            x-bind:aria-checked="theme === 'system' ? 'true' : 'false'"
            x-bind:class="theme === 'system' ? 'bg-surface-container-high' : ''"
            aria-checked="false"
            class="flex w-full items-center gap-2.5 rounded px-3 py-2 font-label text-label-md text-on-surface hover:bg-surface-container-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
        >
            <x-ui.icon name="computer" :size="18" class="text-on-surface-variant" />
            <span class="flex-1 text-left">System</span>
            <x-ui.icon name="check" :size="18" class="text-primary" x-show="theme === 'system'" x-cloak />
        </button>
    </x-ui.dropdown>
</div>
