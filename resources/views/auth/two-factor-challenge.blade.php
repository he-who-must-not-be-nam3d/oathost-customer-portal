<x-layouts::auth title="Two-factor authentication" heading="Two-factor authentication" description="Enter the 6-digit code from your authenticator app, or use one of your recovery codes.">
    <x-form.error-summary />

    <form method="POST" action="{{ route('two-factor.challenge.store') }}" class="flex flex-col gap-4">
        @csrf
        <x-form.input name="code" label="Authentication code" type="text" icon="security" inputmode="numeric" autocomplete="one-time-code" autofocus />
        <x-form.input name="recovery_code" label="Or recovery code" type="text" icon="key" autocomplete="off" />
        <x-ui.button type="submit" size="lg" icon="verified_user" class="mt-2 w-full justify-center">Verify and sign in</x-ui.button>
    </form>

    <x-slot:footer>
        <a href="{{ route('login') }}" class="font-label text-label-lg text-primary underline-offset-4 hover:underline">Use a different account</a>
    </x-slot:footer>
</x-layouts::auth>
