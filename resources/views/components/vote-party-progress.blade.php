@props(['voteParty'])

{{--
    Progress Vote Party + Bansos Misterius. Dipakai di beranda dan halaman Vote.
    @var array{isAvailable: bool, current: int, target: int, isReached: bool, percent: int, remaining: int} $voteParty  (lihat App\Services\VoteParty)
--}}
<div {{ $attributes }}>
    @unless ($voteParty['isAvailable'])
        <p class="rounded-xl bg-ink-950/60 px-4 py-6 text-center text-sm text-iron-400 ring-1 ring-white/5">
            Data Vote Party belum tersedia. Angkanya muncul otomatis setelah server mengirim data.
        </p>
    @else
    {{-- Progress --}}
    <div class="flex items-end justify-between">
        <p>
            <span class="font-display text-5xl text-white">{{ $voteParty['current'] }}</span>
            <span class="text-lg text-iron-400">/ {{ $voteParty['target'] }} vote</span>
        </p>
        <span class="font-display text-2xl text-emerald-400">{{ $voteParty['percent'] }}%</span>
    </div>
    <div class="mt-3 h-4 overflow-hidden rounded-md border-2 border-ink-950 bg-ink-700">
        <div class="h-full bg-[repeating-linear-gradient(90deg,var(--color-emerald-500)_0_14px,var(--color-emerald-400)_14px_28px)] shadow-[inset_0_-3px_0_rgb(0_0_0/0.2)]" style="width: {{ $voteParty['percent'] }}%"></div>
    </div>
    <p class="mt-2 text-sm text-iron-300">
        @if ($voteParty['isReached'])
            Target vote tercapai! Terima kasih untuk semua yang sudah vote.
        @else
            Butuh <span class="font-bold text-white">{{ $voteParty['remaining'] }} vote lagi</span> untuk mencapai target.
        @endif
    </p>

    {{-- Bansos misterius saat target tercapai (isinya dirahasiakan) --}}
    <div @class([
        'mt-4 flex items-center gap-3 rounded-xl border border-dashed p-3',
        'border-gold-400/60 bg-gold-400/10' => $voteParty['isReached'],
        'border-gold-500/40 bg-gold-900/30' => ! $voteParty['isReached'],
    ])>
        <div class="relative grid size-12 shrink-0 place-items-center rounded-lg bg-linear-to-b from-gold-400 to-gold-600 shadow-[inset_0_-4px_0_rgb(0_0_0/0.25),0_0_20px_rgb(var(--theme-rgb)/0.3)]">
            <x-icon name="gift" class="size-6 text-ink-950" />
            @unless ($voteParty['isReached'])
                <span class="absolute -top-1.5 -right-1.5 grid size-5 place-items-center rounded-full bg-ink-950 font-display text-xs text-gold-300 ring-2 ring-gold-500">?</span>
            @endunless
        </div>
        <div class="min-w-0 flex-1">
            <p class="text-sm font-bold text-gold-300">
                @if ($voteParty['isReached'])
                    Bansos sedang dibagikan! 🎉
                @else
                    Bansos Misterius
                @endif
            </p>
            <p class="text-xs text-iron-300">
                @if ($voteParty['isReached'])
                    Semua pemain online kebagian. Cek inventory kamu sekarang!
                @else
                    Kalau target tercapai, semua pemain online dapat bansos. Isinya? Rahasia dong 🤫
                @endif
            </p>
        </div>
        @unless ($voteParty['isReached'])
            <span class="hidden shrink-0 rounded-md bg-ink-950/70 px-2 py-1 font-mono text-sm font-bold tracking-widest text-gold-300 sm:block">???</span>
        @endunless
    </div>
    @endunless
</div>
