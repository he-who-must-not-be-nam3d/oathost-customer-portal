@php
    $useRecovery = $errors->has('recovery_code') || filled(old('recovery_code'));
@endphp

<x-layouts::auth title="Two-factor authentication" heading="Two-factor authentication" description="Confirm your identity to finish signing in.">
    <x-form.error-summary />

    <form method="POST" action="{{ route('two-factor.challenge.store') }}" class="flex flex-col gap-4">
        @csrf

        <div id="code-field" @if($useRecovery) hidden @endif>
            <x-form.input name="code" label="Authentication code" type="text" icon="security" inputmode="numeric" autocomplete="one-time-code" autofocus />
        </div>

        <div id="recovery-field" @if(! $useRecovery) hidden @endif>
            <x-form.input name="recovery_code" label="Recovery code" type="text" icon="key" autocomplete="off" />
        </div>

        <button type="button" id="toggle-recovery" class="self-start font-label text-label-lg text-primary underline-offset-4 hover:underline">
            {{ $useRecovery ? 'Use an authentication code' : 'Use a recovery code' }}
        </button>

        <x-ui.button type="submit" size="lg" icon="verified_user" class="mt-2 w-full justify-center">Verify and sign in</x-ui.button>
    </form>

    <x-slot:footer>
        <a href="{{ route('login') }}" class="font-label text-label-lg text-primary underline-offset-4 hover:underline">Use a different account</a>
    </x-slot:footer>

    <script>
        (() => {
            const codeField = document.getElementById('code-field');
            const recoveryField = document.getElementById('recovery-field');
            const toggle = document.getElementById('toggle-recovery');
            const codeInput = codeField.querySelector('input');
            const recoveryInput = recoveryField.querySelector('input');

            let useRecovery = @json($useRecovery);

            const render = () => {
                codeField.hidden = useRecovery;
                recoveryField.hidden = !useRecovery;

                // Disabled inputs are not submitted
                codeInput.disabled = useRecovery;
                recoveryInput.disabled = !useRecovery;

                toggle.textContent = useRecovery ? 'Use an authentication code' : 'Use a recovery code';
                (useRecovery ? recoveryInput : codeInput).focus();
            };

            toggle.addEventListener('click', () => {
                useRecovery = !useRecovery;
                codeInput.value = '';
                recoveryInput.value = '';
                render();
            });

            render();
        })();
    </script>
</x-layouts::auth>