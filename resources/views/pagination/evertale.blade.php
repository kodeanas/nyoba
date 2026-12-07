{{--
    Pagination bertema gelap Evertale (dipakai semua ->links(), diatur di AppServiceProvider).
    @var \Illuminate\Pagination\LengthAwarePaginator $paginator
    @var array<int, string|array<int, string>> $elements
--}}
@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Navigasi halaman" class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-xs text-iron-500">
            {{ number_format($paginator->firstItem(), 0, ',', '.') }}–{{ number_format($paginator->lastItem(), 0, ',', '.') }}
            dari {{ number_format($paginator->total(), 0, ',', '.') }}
        </p>

        <div class="flex items-center gap-1">
            @if ($paginator->onFirstPage())
                <span class="grid size-9 place-items-center rounded-lg text-iron-600" aria-disabled="true" aria-label="Sebelumnya">
                    <x-icon name="arrow-right" class="size-4 rotate-180" />
                </span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="grid size-9 place-items-center rounded-lg bg-white/5 text-iron-200 transition hover:bg-white/10 hover:text-white" aria-label="Sebelumnya">
                    <x-icon name="arrow-right" class="size-4 rotate-180" />
                </a>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="grid h-9 min-w-6 place-items-center text-sm text-iron-500" aria-hidden="true">{{ $element }}</span>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span class="grid h-9 min-w-9 place-items-center rounded-lg bg-gold-400 px-2 text-sm font-bold text-ink-950" aria-current="page">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" class="grid h-9 min-w-9 place-items-center rounded-lg bg-white/5 px-2 text-sm font-semibold text-iron-200 transition hover:bg-white/10 hover:text-white" aria-label="Halaman {{ $page }}">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="grid size-9 place-items-center rounded-lg bg-white/5 text-iron-200 transition hover:bg-white/10 hover:text-white" aria-label="Berikutnya">
                    <x-icon name="arrow-right" class="size-4" />
                </a>
            @else
                <span class="grid size-9 place-items-center rounded-lg text-iron-600" aria-disabled="true" aria-label="Berikutnya">
                    <x-icon name="arrow-right" class="size-4" />
                </span>
            @endif
        </div>
    </nav>
@endif
