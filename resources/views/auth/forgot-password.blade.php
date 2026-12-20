<x-layouts::auth title="Reset your password" heading="Reset your password" description="Enter your email address and we will send you a link to choose a new password.">
    <x-form.error-summary />

    @if (session('status'))
        <x-ui.alert tone="success">{{ session('status') }}</x-ui.alert>
    @endif

    <form method="POST" action="{{ route('password.email') }}" class="flex flex-col gap-4">
        @csrf
        <x-form.input name="email" label="Email address" type="email" icon="mail" required autofocus autocomplete="email" />
        <x-ui.button type="submit" size="lg" icon="send" class="mt-2 w-full justify-center">Email password reset link</x-ui.button>
    </form>

    <x-slot:footer>
        <a href="{{ route('login') }}" class="font-label text-label-lg text-primary underline-offset-4 hover:underline">Back to sign in</a>
    </x-slot:footer>
</x-layouts::auth>
