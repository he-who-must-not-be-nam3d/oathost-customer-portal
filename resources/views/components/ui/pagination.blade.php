@props(['paginator'])

@if ($paginator->hasPages())
    @php
        $currentPage = $paginator->currentPage();
        $lastPage = $paginator->lastPage();
        $from = $paginator->firstItem() ?? 0;
        $to = $paginator->lastItem() ?? 0;
        $total = $paginator->total();
        $window = max(1, $currentPage - 2);
        $windowEnd = min($lastPage, $currentPage + 2);

        if ($lastPage <= 7) {
            $pages = range(1, $lastPage);
        } else {
            $pages = [1];

            if ($window > 2) {
                $pages[] = '…';
            }

            foreach (range(max(2, $window), min($lastPage - 1, $windowEnd)) as $pageNumber) {
                $pages[] = $pageNumber;
            }

            if ($windowEnd < $lastPage - 1) {
                $pages[] = '…';
            }

            $pages[] = $lastPage;
        }
    @endphp

    <nav {{ $attributes->merge(['class' => 'flex flex-wrap items-center justify-between gap-3 px-4 py-3']) }} aria-label="Pagination">
        <p class="text-body-sm text-on-surface-variant">
            Showing <span class="font-label text-on-surface">{{ $from }}</span> to <span class="font-label text-on-surface">{{ $to }}</span> of <span class="font-label text-on-surface">{{ $total }}</span> results
        </p>

        <div class="flex flex-wrap items-center gap-1">
            @if ($paginator->onFirstPage())
                <span class="inline-flex h-10 items-center gap-1 rounded px-3 font-label text-label-md text-on-surface-variant/50" aria-disabled="true">
                    <x-ui.icon name="chevron_left" :size="18" />
                    <span class="sr-only sm:not-sr-only">Previous</span>
                </span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="inline-flex h-10 items-center gap-1 rounded border border-outline-variant px-3 font-label text-label-md text-on-surface transition-colors duration-100 ease-state hover:bg-surface-container-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary">
                    <x-ui.icon name="chevron_left" :size="18" />
                    <span class="sr-only sm:not-sr-only">Previous</span>
                </a>
            @endif

            @foreach ($pages as $page)
                @if ($page === '…')
                    <span class="inline-flex h-10 min-w-10 items-center justify-center px-1.5 text-body-sm text-on-surface-variant" aria-hidden="true">…</span>
                @elseif ($page === $currentPage)
                    <span aria-current="page" class="inline-flex h-10 min-w-10 items-center justify-center rounded bg-primary px-2.5 font-label text-label-md tabular-nums text-on-primary">{{ $page }}</span>
                @else
                    <a href="{{ $paginator->url($page) }}" class="inline-flex h-10 min-w-10 items-center justify-center rounded border border-outline-variant px-2.5 font-label text-label-md tabular-nums text-on-surface transition-colors duration-100 ease-state hover:bg-surface-container-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary" aria-label="Go to page {{ $page }}">{{ $page }}</a>
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="inline-flex h-10 items-center gap-1 rounded border border-outline-variant px-3 font-label text-label-md text-on-surface transition-colors duration-100 ease-state hover:bg-surface-container-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary">
                    <span class="sr-only sm:not-sr-only">Next</span>
                    <x-ui.icon name="chevron_right" :size="18" />
                </a>
            @else
                <span class="inline-flex h-10 items-center gap-1 rounded px-3 font-label text-label-md text-on-surface-variant/50" aria-disabled="true">
                    <span class="sr-only sm:not-sr-only">Next</span>
                    <x-ui.icon name="chevron_right" :size="18" />
                </span>
            @endif
        </div>
    </nav>
@endif
