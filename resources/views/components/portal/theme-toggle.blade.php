<div
    x-data="{
        theme: document.documentElement.dataset.theme || 'system',
        systemDark: false,
        mediaQuery: null,
        init() {
            this.mediaQuery = window.matchMedia('(prefers-color-scheme: dark)');
            this.systemDark = this.mediaQuery.matches;
            this.mediaQuery.addEventListener?.('change', (event) => {
                this.systemDark = event.matches;
            });
        },
        isDark() {
            return this.theme === 'dark' || (this.theme === 'system' && this.systemDark);
        },
        toggleTheme() {
            const theme = this.isDark() ? 'light' : 'dark';
            this.theme = theme;
            document.documentElement.dataset.theme = theme;

            try {
                window.localStorage.setItem('oathost.theme', theme);
            } catch (error) {}
        },
    }"
>
    <button
        type="button"
        x-on:click="toggleTheme()"
        x-bind:aria-label="isDark() ? 'Switch to light mode' : 'Switch to dark mode'"
        x-bind:aria-pressed="isDark() ? 'true' : 'false'"
        x-bind:title="isDark() ? 'Switch to light mode' : 'Switch to dark mode'"
        class="relative inline-flex h-11 w-11 items-center justify-center rounded border border-outline-variant bg-surface-container-lowest text-on-surface-variant transition-colors duration-100 ease-state hover:bg-surface-container-low hover:text-on-surface focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
    >
        <x-ui.icon name="light_mode" :size="20" x-show="isDark()" x-cloak />
        <x-ui.icon name="dark_mode" :size="20" x-show="! isDark()" x-cloak />
    </button>
</div>
