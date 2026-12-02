@props(['rewards'])

{{--
    Daftar hadiah yang didapat pemain setiap kali vote.
    @var list<string> $rewards
--}}
<div {{ $attributes->merge(['class' => 'rounded-xl border border-emerald-500/25 bg-emerald-500/5 p-4']) }}>
    <div class="flex items-start justify-between gap-3">
        <div>
            <p class="text-sm font-bold text-white">Hadiah setiap kamu vote</p>
            <p class="text-xs text-iron-400">Langsung masuk ke akunmu tiap 1 vote — makin sering vote, makin banyak hadiahnya.</p>
        </div>
        <span class="shrink-0 rounded-md bg-emerald-500 px-2 py-0.5 text-[10px] font-black uppercase text-ink-950">Per vote</span>
    </div>
    <ul class="mt-3 grid grid-cols-2 gap-2 text-sm">
        @foreach ($rewards as $reward)
            <li class="flex items-center gap-2 rounded-lg bg-ink-950/50 px-3 py-2 text-iron-100"><x-icon name="gift" class="shrink-0 text-gold-300" /> {{ $reward }}</li>
        @endforeach
    </ul>
</div>
