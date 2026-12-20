<x-layouts::auth
    title="Application foundation"
    heading="Application foundation"
    description="Application foundation is running. Sign in to access the customer portal."
>
    <livewire:system.framework-check />

    <div class="flex flex-col gap-3 border-t border-outline-variant pt-5 sm:flex-row">
        <x-ui.button :href="route('login')" icon="arrow_forward" class="w-full sm:w-auto">Sign in</x-ui.button>
        <x-ui.button :href="route('register')" variant="secondary" icon="add" class="w-full sm:w-auto">Create account</x-ui.button>
    </div>
</x-layouts::auth>
