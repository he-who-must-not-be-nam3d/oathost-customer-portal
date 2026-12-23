@props(['unreadNotifications' => 0])

<nav {{ $attributes->merge(['class' => 'flex flex-col gap-5']) }} aria-label="Portal navigation">
    @foreach (\App\Support\PortalNavigation::groups((int) $unreadNotifications) as $group)
        <div class="flex flex-col gap-1">
            <span class="px-3 pb-1 font-label text-label-sm uppercase tracking-wider text-on-surface-variant">{{ $group['label'] }}</span>

            @foreach ($group['items'] as $item)
                <a
                    href="{{ $item['url'] }}"
                    @if ($item['active']) aria-current="page" @endif
                    @class([
                        'flex min-h-10 items-center gap-3 rounded px-3 py-2 font-label text-label-lg transition-colors duration-100 ease-state motion-reduce:transition-none max-lg:min-h-11',
                        'justify-between' => $item['badge'] !== null,
                        'bg-surface-variant text-primary' => $item['active'],
                        'text-on-surface hover:bg-surface-container-low' => ! $item['active'],
                    ])
                >
                    <span class="flex items-center gap-3">
                        <x-ui.icon :name="$item['icon']" :size="20" class="{{ $item['active'] ? '' : 'text-on-surface-variant' }}" />
                        <span>{{ $item['label'] }}</span>
                    </span>

                    @if ($item['badge'] !== null)
                        <span class="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-primary px-1.5 font-label text-label-sm tabular-nums text-on-primary" aria-label="{{ $item['badge'] }} unread notifications">{{ $item['badge'] }}</span>
                    @endif
                </a>
            @endforeach
        </div>
    @endforeach
</nav>
