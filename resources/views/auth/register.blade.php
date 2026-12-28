<x-layouts::auth title="Create your account" heading="Create your account" description="One account for your services. We will finish setting it up after you verify your email.">
    @if (session('portal.checkout.continue'))
        <x-ui.alert tone="info">Create your account to continue your order. After email verification and account setup, we will return you to your cart.</x-ui.alert>
    @endif

    <x-form.error-summary />

    <form method="POST" action="{{ route('register.store') }}" class="flex flex-col gap-4">
        @csrf
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.input name="firstname" label="First name" type="text" required autofocus autocomplete="given-name" />
            <x-form.input name="lastname" label="Last name" type="text" required autocomplete="family-name" />
        </div>
        <x-form.input name="email" label="Email address" type="email" icon="mail" required autocomplete="email" />
        <x-form.input name="password" label="Password" type="password" required autocomplete="new-password" revealable />
        <x-form.input name="password_confirmation" label="Confirm password" type="password" required autocomplete="new-password" revealable />
        <x-ui.button type="submit" size="lg" icon="add" class="mt-2 w-full justify-center">Create account</x-ui.button>
    </form>

    <x-slot:footer>
        <p class="text-body-sm text-on-surface-variant">
            Already have an account?
            <a href="{{ route('login') }}" class="font-label text-label-lg text-primary underline-offset-4 hover:underline">Sign in</a>
        </p>
    </x-slot:footer>
</x-layouts::auth>
