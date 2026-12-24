{{--
    Moderasi komentar berita & gallery (global). Sumber: Berita | Gallery. Tab: Perlu ditinjau, Tampil, Disembunyikan, Diblokir.
    @var 'news'|'gallery' $source
    @var array{news: int, gallery: int} $pendingCounts
    @var string $tab
    @var string $search
    @var \Illuminate\Support\Collection<string, int> $statusCounts
    @var int $blockCount
    @var \Illuminate\Pagination\LengthAwarePaginator<\App\Models\NewsComment|\App\Models\GalleryComment>|null $comments
    @var \Illuminate\Pagination\LengthAwarePaginator<\App\Models\CommentBlock>|null $blocks
    @var list<string> $staffNicknames
--}}
@php
    use App\CommentStatus;
    use Illuminate\Support\Str;

    $routes = $source === 'gallery' ? 'admin.gallery-comments' : 'admin.comments';
    $sources = ['news' => ['Berita', 'admin.comments.index'], 'gallery' => ['Gallery', 'admin.gallery-comments.index']];

    $tabs = [
        'pending' => [CommentStatus::Pending->label(), $statusCounts['pending'] ?? 0],
        'visible' => [CommentStatus::Visible->label(), $statusCounts['visible'] ?? 0],
        'hidden' => [CommentStatus::Hidden->label(), $statusCounts['hidden'] ?? 0],
        'blocked' => ['Diblokir', $blockCount],
    ];
    $defaultStaffName = $staffNicknames[0] ?? '';
@endphp

<x-layouts.admin title="Komentar" active="comments" description="Komentar pemain di berita & gallery. Komentar berisi link / kata terlarang{{ $source === 'news' ? ' / dilaporkan' : '' }} masuk Perlu ditinjau.">
    {{-- Sumber komentar --}}
    <nav aria-label="Sumber komentar" class="mb-4 inline-flex rounded-xl bg-ink-950 p-1 ring-1 ring-white/10">
        @foreach ($sources as $sourceValue => [$sourceLabel, $sourceRoute])
            <a href="{{ route($sourceRoute) }}" @if ($sourceValue === $source) aria-current="page" @endif
                class="inline-flex items-center gap-2 rounded-lg px-4 py-1.5 text-sm font-semibold text-iron-400 transition hover:text-white aria-[current=page]:bg-white/10 aria-[current=page]:text-white">
                {{ $sourceLabel }}
                @if ($pendingCounts[$sourceValue] > 0)
                    <span class="rounded-full bg-red-500 px-1.5 text-xs text-white">{{ $pendingCounts[$sourceValue] }}</span>
                @endif
            </a>
        @endforeach
    </nav>

    <div class="mb-5 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <nav aria-label="Status komentar" class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:px-0">
            @foreach ($tabs as $tabValue => [$tabLabel, $count])
                @php $isSelected = $tabValue === $tab; @endphp
                <a href="{{ route($routes.'.index', array_filter(['tab' => $tabValue, 'cari' => $search])) }}"
                    @if ($isSelected) aria-current="page" @endif
                    @class([
                        'inline-flex shrink-0 items-center gap-2 rounded-full border px-3.5 py-1.5 text-sm font-semibold transition',
                        'border-gold-400 bg-gold-400/10 text-gold-200' => $isSelected,
                        'border-white/10 text-iron-300 hover:border-white/25 hover:text-white' => ! $isSelected,
                    ])>
                    {{ $tabLabel }}
                    <span @class(['text-xs', 'rounded-full bg-red-500 px-1.5 text-white' => $tabValue === 'pending' && $count > 0, 'opacity-70' => ! ($tabValue === 'pending' && $count > 0)])>{{ $count }}</span>
                </a>
            @endforeach
        </nav>

        @if ($tab !== 'blocked')
            <form method="GET" action="{{ route($routes.'.index') }}" role="search" class="lg:w-80">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <label for="cari" class="sr-only">Cari nickname atau isi komentar</label>
                <input id="cari" name="cari" type="search" value="{{ $search }}" placeholder="Cari nickname atau isi komentar" class="admin-input mt-0">
            </form>
        @endif
    </div>

    @if ($tab === 'blocked')
        @if ($blocks->isEmpty())
            <div class="card grid place-items-center px-6 py-14 text-center">
                <span class="grid size-14 place-items-center rounded-2xl bg-white/5 text-iron-300"><x-icon name="ban" class="size-7" /></span>
                <h2 class="mt-4 font-display text-xl text-white">Belum ada yang diblokir</h2>
                <p class="mt-1 text-sm text-iron-400">Blokir nickname atau IP dari tombol Blokir di setiap komentar.</p>
            </div>
        @else
            <ul class="card divide-y divide-white/5">
                @foreach ($blocks as $block)
                    <li class="flex flex-wrap items-center gap-3 p-4">
                        <span class="rounded-md bg-red-500/15 px-2 py-1 text-xs font-bold text-red-300">{{ $block->type->label() }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold text-white">{{ $block->label }}</p>
                            <p class="text-xs text-iron-400">{{ $block->reason ?: 'Tanpa alasan' }} · {{ $block->created_at->format('d M Y H:i') }}</p>
                        </div>
                        <form method="POST" action="{{ route('admin.comments.unblock', $block) }}" data-confirm-label="Buka blokir" data-confirm-tone="primary" data-confirm="Buka blokir {{ $block->label }}?">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-white/5 px-3 py-2 text-xs font-semibold text-iron-100 hover:bg-white/10">
                                <x-icon name="check" /> Buka blokir
                            </button>
                        </form>
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $blocks->links() }}</div>
        @endif
    @elseif ($comments->isEmpty())
        <div class="card grid place-items-center px-6 py-14 text-center">
            <span class="grid size-14 place-items-center rounded-2xl bg-white/5 text-iron-300"><x-icon name="message" class="size-7" /></span>
            <h2 class="mt-4 font-display text-xl text-white">{{ $search !== '' ? "Tidak ada komentar \"{$search}\"" : ($tab === 'pending' ? 'Tidak ada yang perlu ditinjau' : 'Belum ada komentar') }}</h2>
            <p class="mt-1 text-sm text-iron-400">{{ $tab === 'pending' ? 'Aman! Semua komentar sudah dicek.' : 'Komentar pemain akan muncul di sini.' }}</p>
        </div>
    @else
        <ul class="space-y-3">
            @foreach ($comments as $comment)
                <li class="card p-4 sm:p-5" id="komentar-{{ $comment->id }}">
                    <div class="flex items-start gap-3">
                        <img src="https://mc-heads.net/avatar/{{ $comment->author_name }}/64" alt="" width="40" height="40" loading="lazy"
                            class="size-10 shrink-0 rounded-md bg-ink-700 [image-rendering:pixelated]">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                <span class="font-semibold text-white">{{ $comment->author_name }}</span>
                                <time class="text-xs text-iron-400" datetime="{{ $comment->created_at->toIso8601String() }}" title="{{ $comment->created_at->format('d M Y H:i') }}">{{ $comment->created_at->diffForHumans() }}</time>
                                @if ($comment->ip_hash)
                                    <span class="font-mono text-[11px] text-iron-500" title="Hash IP (bukan IP asli)">IP#{{ substr($comment->ip_hash, 0, 8) }}</span>
                                @endif
                                @if ($comment->held_reason)
                                    <span class="inline-flex items-center gap-1 rounded-full bg-gold-500/15 px-2 py-0.5 text-xs font-bold text-gold-200"><x-icon name="alert" class="size-3.5" /> {{ $comment->held_reason }}</span>
                                @endif
                                @if (($comment->reports_count ?? 0) > 0)
                                    <span class="inline-flex items-center gap-1 text-xs font-semibold text-red-300"><x-icon name="flag" class="size-3.5" /> {{ $comment->reports_count }} laporan</span>
                                @endif
                                @isset($comment->likes_count)
                                    <span class="inline-flex items-center gap-1 text-xs text-iron-400"><x-icon name="heart" class="size-3.5" /> {{ $comment->likes_count }}</span>
                                @endisset
                            </div>
                            <p class="mt-0.5 truncate text-xs text-iron-500">
                                @if ($source === 'gallery')
                                    @if ($comment->parent) membalas <span class="text-iron-300">{{ $comment->parent->author_name }}</span> @endif
                                    di
                                    <a href="{{ route('server.gallery.show', ['server' => $adminServer, 'galleryPost' => $comment->post]) }}" target="_blank" rel="noopener" class="text-iron-300 hover:text-white">postingan #{{ $comment->post->id }}: {{ Str::limit($comment->post->caption, 60) }}</a>
                                @else
                                    di
                                    <a href="{{ route('server.news.show', $comment->post) }}#komentar" target="_blank" rel="noopener" class="text-iron-300 hover:text-white">{{ $comment->post->title }}</a>
                                @endif
                            </p>
                            <p class="mt-2 text-sm/relaxed whitespace-pre-line break-words text-iron-100">{{ $comment->body }}</p>

                            @foreach ($comment->replies as $reply)
                                <div class="mt-3 flex items-start gap-2 rounded-lg border-l-2 border-gold-400 bg-gold-400/5 px-3 py-2">
                                    <x-icon name="reply" class="mt-0.5 size-3.5 shrink-0 text-gold-300" />
                                    <div class="min-w-0 flex-1 text-sm">
                                        <span class="font-semibold text-gold-200">{{ $reply->author_name }}</span>
                                        <span class="ml-1 rounded bg-gold-400 px-1 text-[10px] font-black uppercase text-ink-950">Staff</span>
                                        <p class="mt-0.5 whitespace-pre-line break-words text-iron-200">{{ $reply->body }}</p>
                                    </div>
                                    <form method="POST" action="{{ route($routes.'.destroy', $reply) }}" data-confirm="Hapus balasan ini?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-iron-500 hover:text-red-300" title="Hapus balasan"><x-icon name="trash" /><span class="sr-only">Hapus balasan</span></button>
                                    </form>
                                </div>
                            @endforeach

                            {{-- Aksi --}}
                            <div class="mt-3 flex flex-wrap gap-2">
                                @if ($comment->status !== CommentStatus::Visible)
                                    <form method="POST" action="{{ route($routes.'.approve', $comment) }}">
                                        @csrf
                                        <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-500/15 px-3 py-2 text-xs font-semibold text-emerald-300 hover:bg-emerald-500/25">
                                            <x-icon name="check" /> {{ $comment->status === CommentStatus::Pending ? 'Setujui' : 'Tampilkan lagi' }}
                                        </button>
                                    </form>
                                @endif
                                @if ($comment->status !== CommentStatus::Hidden)
                                    <form method="POST" action="{{ route($routes.'.hide', $comment) }}">
                                        @csrf
                                        <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-white/5 px-3 py-2 text-xs font-semibold text-iron-100 hover:bg-white/10">
                                            <x-icon name="eye" /> Sembunyikan
                                        </button>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route($routes.'.destroy', $comment) }}" data-confirm="Hapus komentar {{ $comment->author_name }} permanen?">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-red-500/10 px-3 py-2 text-xs font-semibold text-red-300 hover:bg-red-500/20">
                                        <x-icon name="trash" /> Hapus
                                    </button>
                                </form>

                                <details class="group w-full sm:w-auto" @if ($errors->hasBag('reply'.$comment->id)) open @endif>
                                    <summary class="inline-flex cursor-pointer list-none items-center gap-1.5 rounded-lg bg-gold-400/10 px-3 py-2 text-xs font-semibold text-gold-200 hover:bg-gold-400/20">
                                        <x-icon name="reply" /> Balas
                                    </summary>
                                    <form method="POST" action="{{ route($routes.'.reply', $comment) }}" class="mt-2 space-y-2 sm:w-96">
                                        @csrf
                                        <input name="author_name" type="text" maxlength="16" value="{{ old('author_name', $defaultStaffName) }}" placeholder="Nickname staff"
                                            class="admin-input mt-0 font-mono" aria-label="Balas sebagai">
                                        <textarea name="body" rows="3" maxlength="1000" class="admin-input mt-0" placeholder="Tulis balasan sebagai staff…" aria-label="Isi balasan"></textarea>
                                        @foreach ($errors->getBag('reply'.$comment->id)->all() as $message)
                                            <p class="admin-error">{{ $message }}</p>
                                        @endforeach
                                        <button type="submit" class="btn-block bg-gold-400 px-4 py-2 text-xs text-ink-950"><x-icon name="reply" /> Kirim balasan</button>
                                    </form>
                                </details>

                                <details class="w-full sm:w-auto">
                                    <summary class="inline-flex cursor-pointer list-none items-center gap-1.5 rounded-lg bg-red-500/10 px-3 py-2 text-xs font-semibold text-red-300 hover:bg-red-500/20">
                                        <x-icon name="ban" /> Blokir
                                    </summary>
                                    <form method="POST" action="{{ route($routes.'.block', $comment) }}" class="mt-2 space-y-2 sm:w-96">
                                        @csrf
                                        <div class="flex gap-2 text-sm">
                                            <label class="flex flex-1 cursor-pointer items-center gap-2 rounded-lg border border-white/10 px-3 py-2 has-checked:border-red-400 has-checked:bg-red-500/10">
                                                <input type="radio" name="type" value="nickname" checked class="accent-red-500"> Nickname
                                            </label>
                                            <label @class(['flex flex-1 items-center gap-2 rounded-lg border border-white/10 px-3 py-2 has-checked:border-red-400 has-checked:bg-red-500/10', 'cursor-pointer' => $comment->ip_hash, 'opacity-40' => ! $comment->ip_hash])>
                                                <input type="radio" name="type" value="ip" class="accent-red-500" @disabled(! $comment->ip_hash)> IP
                                            </label>
                                        </div>
                                        <input name="reason" type="text" maxlength="200" placeholder="Alasan (opsional)" class="admin-input mt-0" aria-label="Alasan blokir">
                                        <label class="flex items-center gap-2 text-xs text-iron-300">
                                            <input type="checkbox" name="hide_existing" value="1" checked class="size-4 accent-red-500"> Sembunyikan juga semua komentarnya
                                        </label>
                                        <button type="submit" class="btn-block bg-red-500 px-4 py-2 text-xs text-white"><x-icon name="ban" /> Blokir</button>
                                    </form>
                                </details>
                            </div>
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $comments->links() }}</div>
    @endif
</x-layouts.admin>
