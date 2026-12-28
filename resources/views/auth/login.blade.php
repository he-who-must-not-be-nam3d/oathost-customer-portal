<x-layouts::auth title="Sign in" heading="Sign in" description="Manage your hosting, domains and account.">
    <x-form.error-summary />

    @if (session('status'))
        <x-ui.alert tone="success">{{ session('status') }}</x-ui.alert>
    @endif

    @if (session('portal.checkout.continue'))
        <x-ui.alert tone="info">Sign in to continue your order. If your account still needs setup, we will return you to your cart when it is ready.</x-ui.alert>
    @endif

    <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-4">
        @csrf
        <x-form.input name="email" label="Email address" type="email" icon="mail" required autofocus autocomplete="email" />
        <x-form.input name="password" label="Password" type="password" icon="lock" required autocomplete="current-password" revealable />
        <div class="-mt-1 flex justify-end">
            <a href="{{ route('password.request') }}" class="font-label text-label-lg text-primary underline-offset-4 hover:underline">Forgot password?</a>
        </div>
        <x-form.checkbox name="remember" label="Remember me" class="mt-1" />
        <x-ui.button type="submit" size="lg" icon="arrow_forward" class="mt-2 w-full justify-center">Sign in</x-ui.button>
    </form>

    <div class="flex items-center gap-3 text-label-sm font-label uppercase tracking-wide text-on-surface-variant">
        <span class="h-px flex-1 bg-outline-variant"></span>
        or
        <span class="h-px flex-1 bg-outline-variant"></span>
    </div>

    <x-ui.button href="{{ route('auth.google.redirect') }}" variant="secondary" size="lg" class="w-full justify-center">Continue with Google</x-ui.button>

    <x-slot:footer>
        <p class="text-body-sm text-on-surface-variant">
            New to {{ config('app.name') }}?
            <a href="{{ route('register') }}" class="font-label text-label-lg text-primary underline-offset-4 hover:underline">Create an account</a>
        </p>
    </x-slot:footer>
</x-layouts::auth>
