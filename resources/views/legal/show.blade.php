{{--
    Halaman legal network (LegalPageController). Isi Markdown diatur di Global Setting → Halaman legal.
    @var \App\LegalPage $page
    @var \Illuminate\Support\HtmlString $bodyHtml
--}}
<x-layouts.app :title="$page->title().' — Evertale Network'" active="">
    <article class="mx-auto max-w-3xl px-4 pt-8 pb-20">
        <header class="border-b border-white/10 pb-6">
            <p class="text-xs font-bold uppercase tracking-[0.3em] text-gold-400">Evertale Network</p>
            <h1 class="mt-1 font-display text-4xl text-white sm:text-5xl">{{ $page->title() }}</h1>
            <p class="mt-2 text-sm text-iron-400">Terakhir diperbarui {{ $page->updatedAt()->locale('id')->translatedFormat('j F Y') }}</p>
        </header>

        <div class="news-content mt-8">{{ $bodyHtml }}</div>

        <nav class="mt-12 flex flex-wrap gap-2 border-t border-white/10 pt-6 text-sm" aria-label="Halaman legal lainnya">
            @foreach (\App\LegalPage::cases() as $otherPage)
                @continue($otherPage === $page)
                <a href="{{ route('legal.show', $otherPage) }}" class="inline-flex items-center gap-1.5 rounded-full border border-white/10 px-3.5 py-1.5 font-semibold text-iron-300 transition hover:border-white/25 hover:text-white">
                    {{ $otherPage->title() }} <x-icon name="arrow-right" class="size-4" />
                </a>
            @endforeach
        </nav>
    </article>
</x-layouts.app>
