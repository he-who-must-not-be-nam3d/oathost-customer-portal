@props(['items' => []])

<nav {{ $attributes->merge(['class' => 'flex items-center gap-1.5 text-body-sm text-on-surface-variant']) }} aria-label="Breadcrumb">
    @foreach ($items as $item)
        @if (! $loop->first)
            <x-ui.icon name="chevron_right" :size="16" class="text-on-surface-variant/70" />
        @endif

        @if (! $loop->last && ! empty($item['url']))
            <a href="{{ $item['url'] }}" class="rounded-sm transition-colors duration-100 ease-state hover:text-on-surface focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary">{{ $item['label'] }}</a>
        @elseif ($loop->last)
            <span aria-current="page" class="truncate font-label text-title-sm text-on-surface">{{ $item['label'] }}</span>
        @else
            <span>{{ $item['label'] }}</span>
        @endif
    @endforeach
</nav>
