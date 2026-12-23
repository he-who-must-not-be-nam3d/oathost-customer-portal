@props(['title' => 'Please fix the following:'])

@if (isset($errors) && $errors->any())
    <div role="alert" {{ $attributes->merge(['class' => 'rounded-md border border-outline-variant bg-error-container p-4 text-on-error-container']) }}>
        <div class="flex items-start gap-3">
            <x-ui.icon name="error" :size="20" class="mt-0.5 shrink-0" />
            <div class="min-w-0">
                <p class="font-label text-label-lg">{{ $title }}</p>
                <ul class="mt-1 list-disc space-y-0.5 pl-5 text-body-sm">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
@endif
