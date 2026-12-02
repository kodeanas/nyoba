@props(['post'])

{{--
    Kartu berita (beranda & halaman daftar berita). Butuh visible_comments_count & likes_count bila ingin angka akurat.
    @var \App\Models\NewsPost $post
--}}
@php $url = route('evertalemc.news.show', $post); @endphp

<article {{ $attributes->class('card overflow-hidden') }}>
    @if ($post->coverUrl())
        <a href="{{ $url }}" class="block aspect-video overflow-hidden border-b border-white/8 bg-ink-950" tabindex="-1" aria-hidden="true">
            <img src="{{ $post->coverUrl() }}" alt="" loading="lazy" class="size-full object-cover transition duration-300 hover:scale-[1.02]">
        </a>
    @endif

    <header class="flex items-start justify-between gap-4 border-b border-white/8 p-5">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <span class="rounded px-2 py-0.5 text-xs font-bold {{ $post->tag->badgeClass() }}">{{ $post->tag->label() }}</span>
                @if ($post->is_pinned)
                    <span class="inline-flex items-center gap-1 text-xs font-semibold text-gold-300"><x-icon name="pin" class="size-3.5" /> Disematkan</span>
                @endif
            </div>
            <h3 class="mt-2 text-lg font-bold text-gold-300">
                <a href="{{ $url }}" class="hover:text-gold-200">{{ $post->title }}</a>
            </h3>
        </div>
        <div class="flex shrink-0 items-center gap-3 text-right">
            <div>
                <p class="text-sm font-semibold text-emerald-400">{{ $post->author_name }}</p>
                <p class="text-xs text-iron-400"><time datetime="{{ $post->published_at->toIso8601String() }}" title="{{ $post->published_at->format('d M Y H:i') }}">{{ $post->published_at->diffForHumans() }}</time></p>
            </div>
            <img src="https://mc-heads.net/avatar/{{ $post->author_name }}/64" alt="Skin {{ $post->author_name }}" width="40" height="40"
                class="size-10 rounded-md bg-ink-700 [image-rendering:pixelated]" loading="lazy">
        </div>
    </header>
    <p class="p-5 text-sm/relaxed text-iron-300">{{ $post->excerpt }}</p>
    <footer class="flex flex-wrap items-center justify-between gap-3 px-5 pb-5">
        <div class="flex gap-2 text-xs text-iron-300">
            <span class="flex items-center gap-1.5 rounded-md bg-white/5 px-2.5 py-1.5" title="Dilihat"><x-icon name="eye" class="size-3.5" /> {{ number_format($post->views_count, 0, ',', '.') }}</span>
            <span class="flex items-center gap-1.5 rounded-md bg-white/5 px-2.5 py-1.5" title="Komentar"><x-icon name="message" class="size-3.5" /> {{ $post->visible_comments_count ?? 0 }}</span>
            <span class="flex items-center gap-1.5 rounded-md bg-white/5 px-2.5 py-1.5" title="Suka"><x-icon name="heart" class="size-3.5" /> {{ $post->likes_count ?? 0 }}</span>
        </div>
        <a href="{{ $url }}" class="flex items-center gap-1.5 rounded-md bg-white/5 px-3 py-1.5 text-xs font-semibold text-iron-200 hover:bg-white/10">
            Baca selengkapnya <x-icon name="arrow-right" class="size-3.5" />
        </a>
    </footer>
</article>
