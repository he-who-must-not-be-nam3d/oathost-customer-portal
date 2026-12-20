<x-layouts::portal title="Account details">
    <div class="mx-auto flex w-full max-w-2xl flex-col gap-6">
        <x-ui.page-header
            title="Account details"
            description="These details are used to set up your customer account. They are only requested once."
            :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Account', 'url' => route('account.show')], ['label' => 'Account details']]"
        />

        <x-ui.card>
            <x-form.error-summary />

            <form method="POST" action="{{ route('account.details.update') }}" class="grid gap-4 sm:grid-cols-2">
                @csrf
                @method('PUT')

                <div class="grid gap-4 sm:col-span-2 sm:grid-cols-2">
                    <x-form.input name="companyname" label="Company name (optional)" type="text" :value="$user->companyname" autocomplete="organization" />
                    <x-form.input name="phonenumber" label="Phone number" type="tel" :value="$user->phonenumber" required autocomplete="tel" />
                    <x-form.input name="address1" label="Address line 1" type="text" :value="$user->address1" required autocomplete="address-line1" class="sm:col-span-2" />
                    <x-form.input name="address2" label="Address line 2 (optional)" type="text" :value="$user->address2" autocomplete="address-line2" class="sm:col-span-2" />
                    <x-form.input name="city" label="City" type="text" :value="$user->city" required autocomplete="address-level2" />
                    <x-form.input name="state" label="State / region" type="text" :value="$user->state" required autocomplete="address-level1" />
                    <x-form.input name="postcode" label="Postal code" type="text" :value="$user->postcode" required autocomplete="postal-code" />
                    <x-form.input name="country" label="Country code" type="text" :value="$user->country" required maxlength="2" autocomplete="country" placeholder="US" hint="Two-letter ISO country code." />
                </div>

                <x-form.actions align="left" class="mt-5 sm:col-span-2">
                    <x-ui.button type="submit" icon="check_circle">Save details</x-ui.button>
                </x-form.actions>
            </form>
        </x-ui.card>
    </div>
</x-layouts::portal>
