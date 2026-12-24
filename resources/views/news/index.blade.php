{{--
    Daftar berita (global untuk semua server), bisa difilter per label.
    @var \Illuminate\Pagination\LengthAwarePaginator<\App\Models\NewsPost> $posts
    @var \App\NewsTag|null $selectedTag
--}}
@php
    use App\NewsTag;
@endphp

<x-layouts.app :title="($selectedTag ? $selectedTag->label().' — ' : '').'Berita — '.\App\Models\Server::current()?->name" active="berita">
    <div class="mx-auto max-w-3xl px-4 pt-6 pb-16">
        <p class="text-xs font-bold uppercase tracking-[0.25em] text-amethyst-400">Evertale Network</p>
        <h1 class="font-display text-4xl text-white">Berita & Pengumuman</h1>
        <p class="mt-1 text-sm text-iron-400">Update, event, dan info terbaru dari semua server Evertale.</p>

        <nav aria-label="Filter label" class="-mx-4 mt-5 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:px-0">
            @foreach ([null, ...NewsTag::cases()] as $tag)
                @php $isSelected = $tag === $selectedTag; @endphp
                <a href="{{ route('server.news.index', $tag ? ['tag' => $tag->value] : []) }}" @if ($isSelected) aria-current="page" @endif
                    @class([
                        'shrink-0 rounded-full border px-3.5 py-1.5 text-sm font-semibold transition',
                        'border-gold-400 bg-gold-400/10 text-gold-200' => $isSelected,
                        'border-white/10 text-iron-300 hover:border-white/25 hover:text-white' => ! $isSelected,
                    ])>{{ $tag?->label() ?? 'Semua' }}</a>
            @endforeach
        </nav>

        <div class="mt-6 space-y-4">
            @forelse ($posts as $post)
                <x-news-card :post="$post" />
            @empty
                <div class="card grid place-items-center px-6 py-14 text-center">
                    <span class="grid size-14 place-items-center rounded-2xl bg-white/5 text-iron-300"><x-icon name="newspaper" class="size-7" /></span>
                    <h2 class="mt-4 font-display text-xl text-white">Belum ada berita{{ $selectedTag ? ' '.$selectedTag->label() : '' }}</h2>
                    <p class="mt-1 text-sm text-iron-400">Pantau terus halaman ini ya!</p>
                </div>
            @endforelse
        </div>

        <div class="mt-6">{{ $posts->links() }}</div>
    </div>
</x-layouts.app>
