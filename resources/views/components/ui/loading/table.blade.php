@props([
    'headings' => [],
    'columns' => 3,
    'label' => 'Loading table data',
    'size' => 'md',
    'minHeight' => 'h-40',
    'framed' => true,
])

@php
    $normalizedHeadings = collect($headings)
        ->map(static function (mixed $heading): array {
            if (is_array($heading)) {
                return [
                    'label' => $heading['label'] ?? '',
                    'align' => $heading['align'] ?? 'left',
                ];
            }

            return [
                'label' => (string) $heading,
                'align' => 'left',
            ];
        })
        ->values();

    if ($normalizedHeadings->isEmpty()) {
        $normalizedHeadings = collect(array_fill(0, max(1, (int) $columns), ''))
            ->map(static fn (): array => ['label' => '', 'align' => 'left']);
    }

    $columnCount = $normalizedHeadings->count();
@endphp

<div role="status" aria-live="polite" {{ $attributes->merge(['class' => 'relative']) }}>
    <span class="sr-only">{{ $label }}</span>
    <x-ui.table :framed="$framed">
        <x-ui.table.head>
            <x-ui.table.row>
                @foreach ($normalizedHeadings as $heading)
                    <x-ui.table.heading :align="$heading['align']">{{ $heading['label'] }}</x-ui.table.heading>
                @endforeach
            </x-ui.table.row>
        </x-ui.table.head>
        <x-ui.table.body>
            @for ($row = 0; $row < 3; $row++)
                <x-ui.table.row>
                    @foreach ($normalizedHeadings as $heading)
                        <x-ui.table.cell :align="$heading['align']">
                            <x-ui.skeleton class="h-4 {{ $heading['align'] === 'right' ? 'ml-auto w-16' : 'w-full max-w-32' }}" />
                        </x-ui.table.cell>
                    @endforeach
                </x-ui.table.row>
            @endfor
        </x-ui.table.body>
    </x-ui.table>
</div>
