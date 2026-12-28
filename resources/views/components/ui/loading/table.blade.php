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

<x-ui.table :framed="$framed" {{ $attributes }}>
    <x-ui.table.head>
        <x-ui.table.row>
            @foreach ($normalizedHeadings as $heading)
                <x-ui.table.heading :align="$heading['align']">{{ $heading['label'] }}</x-ui.table.heading>
            @endforeach
        </x-ui.table.row>
    </x-ui.table.head>
    <x-ui.table.body>
        <tr>
            <td colspan="{{ $columnCount }}" class="p-0">
                <div class="relative {{ $minHeight }}">
                    <x-ui.loading.overlay class="rounded-b-md" :size="$size" :label="$label" />
                </div>
            </td>
        </tr>
    </x-ui.table.body>
</x-ui.table>
