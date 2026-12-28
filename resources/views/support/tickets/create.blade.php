<x-layouts::portal title="Open a support ticket">
    <x-ui.page-header
        title="Open a ticket"
        description="Your request will be sent to our support team under your account."
        :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Support tickets', 'url' => route('support.tickets.index')], ['label' => 'Open a ticket']]"
    />

    <x-form.error-summary />

    @if ($loadError)
        <x-ui.alert tone="danger">Support departments could not be loaded right now. Please try again later.</x-ui.alert>
    @elseif (count($departments) === 0)
        <x-ui.alert tone="warning" title="Ticket creation is not configured">
            Support ticket creation is temporarily unavailable. Please try again later or contact support.
        </x-ui.alert>
    @else
        @php
            $departmentOptions = collect($departments)->mapWithKeys(fn ($department) => [$department->id => $department->name])->all();
        @endphp

        <x-ui.card>
            <form method="POST" action="{{ route('support.tickets.store') }}" enctype="multipart/form-data">
                @csrf
                <div class="flex flex-col gap-4">
                    <x-form.select name="department_id" label="Department" :options="$departmentOptions" :selected="old('department_id')" required />
                    <x-form.input name="subject" label="Subject" type="text" maxlength="200" :value="$prefillSubject" required />
                    <x-form.select name="priority" label="Priority" :options="['Low' => 'Low', 'Medium' => 'Medium', 'High' => 'High']" selected="Medium" required />
                    <x-form.textarea name="message" label="Message" rows="8" maxlength="20000" :value="$prefillMessage" required />
                    <x-form.file
                        name="attachments[]"
                        label="Attachments (up to 3 files, 2 MB each)"
                        accept=".pdf,.jpg,.jpeg,.png,.gif,.txt,.zip"
                        multiple
                        hint="Allowed formats: PDF, JPG, PNG, GIF, TXT and ZIP."
                        :error="$errors->first('attachments') ?: $errors->first('attachments.*')"
                    />
                    @error('ticket')
                        <x-ui.alert tone="danger">{{ $message }}</x-ui.alert>
                    @enderror
                </div>

                <x-form.actions align="left" class="mt-5">
                    <x-ui.button type="submit" icon="send">Submit ticket</x-ui.button>
                </x-form.actions>
            </form>
        </x-ui.card>
    @endif
</x-layouts::portal>
