<x-layouts::auth
    title="Set up your portal password"
    heading="Set up your portal password"
    description="Finish activating portal access for {{ $email }}."
>
    <x-form.error-summary />

    @if (session('status'))
        <x-ui.alert tone="success">{{ session('status') }}</x-ui.alert>
    @endif

    @if ($codeSent)
        <p class="text-body-sm text-on-surface-variant">
            Enter the six-digit code sent to your email and choose a new password. The code expires in {{ $codeExpiresInMinutes }} minutes.
        </p>

        <form method="POST" action="{{ route('portal.invitation.complete', $token) }}" class="flex flex-col gap-4">
            @csrf
            <x-form.input
                name="code"
                label="Email verification code"
                type="text"
                inputmode="numeric"
                autocomplete="one-time-code"
                pattern="[0-9]{6}"
                minlength="6"
                maxlength="6"
                required
                autofocus
            />
            <x-form.input name="password" label="New password" type="password" revealable required autocomplete="new-password" />
            <x-form.input name="password_confirmation" label="Confirm new password" type="password" revealable required autocomplete="new-password" />
            <x-ui.button type="submit" size="lg" icon="lock" class="mt-1 w-full justify-center">Verify code and set password</x-ui.button>
        </form>

        <form method="POST" action="{{ route('portal.invitation.send-code', $token) }}">
            @csrf
            <x-ui.button type="submit" variant="ghost" class="w-full justify-center">Send a new code</x-ui.button>
        </form>
    @else
        <p class="text-body-sm text-on-surface-variant">
            We will send a one-time verification code to {{ $email }}. Your password is not saved until you enter the correct code.
        </p>

        <form method="POST" action="{{ route('portal.invitation.send-code', $token) }}" class="flex flex-col gap-4">
            @csrf
            <x-ui.button type="submit" size="lg" icon="mail" class="w-full justify-center">Email me a verification code</x-ui.button>
        </form>
    @endif

    <x-slot:footer>
        <a href="{{ route('login') }}" class="font-label text-label-lg text-primary underline-offset-4 hover:underline">Back to sign in</a>
    </x-slot:footer>
</x-layouts::auth>
