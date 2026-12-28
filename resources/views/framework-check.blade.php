<x-layouts::auth
    title="Livewire diagnostic"
    heading="Livewire diagnostic"
    description="Test a Livewire request to this portal. This counter does not call WHMCS."
>
    <livewire:system.framework-check />

    <p class="text-body-sm text-on-surface-variant">
        Each click sends a Livewire update request to Laravel and increments this page's counter. It does not test WHMCS or its API.
    </p>

    <div class="flex flex-col gap-3 border-t border-outline-variant pt-5 sm:flex-row">
        <x-ui.button :href="route('login')" icon="arrow_forward" class="w-full sm:w-auto">Sign in</x-ui.button>
        <x-ui.button :href="route('register')" variant="secondary" icon="add" class="w-full sm:w-auto">Create account</x-ui.button>
    </div>
</x-layouts::auth>
