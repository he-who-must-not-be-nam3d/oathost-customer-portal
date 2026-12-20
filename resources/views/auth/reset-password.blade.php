<x-layouts::auth title="Choose a new password" heading="Choose a new password" description="Enter a new password for your account.">
    <x-form.error-summary />

    <form method="POST" action="{{ route('password.store') }}" class="flex flex-col gap-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-form.input name="email" label="Email address" type="email" icon="mail" :value="$email" required autocomplete="email" />
        <x-form.input name="password" label="New password" type="password" required autocomplete="new-password" revealable />
        <x-form.input name="password_confirmation" label="Confirm new password" type="password" required autocomplete="new-password" revealable />
        <x-ui.button type="submit" size="lg" icon="lock" class="mt-2 w-full justify-center">Reset password</x-ui.button>
    </form>

    <x-slot:footer>
        <a href="{{ route('login') }}" class="font-label text-label-lg text-primary underline-offset-4 hover:underline">Back to sign in</a>
    </x-slot:footer>
</x-layouts::auth>
