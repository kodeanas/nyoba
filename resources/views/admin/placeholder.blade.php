{{--
    Halaman sementara untuk setiap menu admin. Data ($active, $title, $description, $plannedFeatures) dikirim dari routes/web.php.
    Ganti view ini per menu ketika isi halamannya mulai dibuat.
--}}
<x-layouts.admin :title="$title" :active="$active" :description="$description">
    <div class="card grid place-items-center px-6 py-16 text-center">
        <span class="grid size-16 place-items-center rounded-2xl bg-gold-400/10 text-gold-300">
            <x-icon name="construction" class="size-8" />
        </span>
        <h2 class="mt-4 font-display text-2xl text-white">Halaman {{ $title }} segera dibuat</h2>
        <p class="mt-1 max-w-md text-sm text-iron-400">Layout sudah siap. Isi halaman ini akan dikerjakan berikutnya.</p>

        @if ($plannedFeatures !== [])
            <ul class="mt-6 flex max-w-xl flex-wrap justify-center gap-2 text-xs">
                @foreach ($plannedFeatures as $feature)
                    <li class="rounded-full border border-white/10 bg-white/5 px-3 py-1 font-semibold text-iron-200">{{ $feature }}</li>
                @endforeach
            </ul>
        @endif
    </div>
</x-layouts.admin>
