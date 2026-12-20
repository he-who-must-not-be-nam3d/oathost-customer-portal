<x-layouts::auth title="Verify your email" heading="Verify your email">
    <x-slot:header>
        <div class="flex flex-col gap-1">
            <h1 class="font-headline text-headline-md text-on-surface">Verify your email</h1>
            <p class="text-body-md text-on-surface-variant">
                We sent a verification link to <strong class="font-label text-on-surface">{{ auth()->user()->email }}</strong>. Verify your email to finish preparing your account.
            </p>
        </div>
    </x-slot:header>

    @if (session('status'))
        <x-ui.alert tone="success">{{ session('status') }}</x-ui.alert>
    @endif

    <form method="POST" action="{{ route('verification.send') }}">
        @csrf
        <x-ui.button type="submit" size="lg" icon="mail" class="w-full justify-center">Resend verification email</x-ui.button>
    </form>

    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <x-ui.button type="submit" variant="secondary" size="lg" icon="logout" class="w-full justify-center">Sign out</x-ui.button>
    </form>
</x-layouts::auth>
