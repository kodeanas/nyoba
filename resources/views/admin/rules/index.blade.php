{{--
    Isi halaman Rules server aktif: pengantar + daftar bagian. Urutan di sini = urutan di halaman Rules.
    @var \App\Models\Server $server
    @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\RuleSection> $sections
--}}
<x-layouts.admin title="Rules" active="rules"
    description="Halaman Rules {{ $adminServer->name }}. Tanggal &quot;Terakhir diubah&quot; ikut diperbarui setiap ada perubahan.">
    <x-slot:actions>
        @if ($adminServer->isPublic())
            <a href="{{ route('server.rules', ['server' => $adminServer]) }}" target="_blank" rel="noopener"
                class="inline-flex items-center gap-1.5 rounded-lg bg-white/5 px-3 py-2 text-sm font-semibold text-iron-100 transition hover:bg-white/10">
                Lihat halaman
            </a>
        @endif
        <a href="{{ route('admin.rules.create') }}" class="btn-block bg-gold-400 text-sm text-ink-950">
            <x-icon name="plus" /> Tambah Bagian
        </a>
    </x-slot:actions>

    <form method="POST" action="{{ route('admin.rules.intro') }}" class="card p-5 sm:p-6">
        @csrf
        @method('PUT')
        <label for="rules_intro" class="admin-label">Pengantar</label>
        <textarea id="rules_intro" name="rules_intro" rows="3" maxlength="1000" class="admin-input"
            placeholder="mis. Main di server ini berarti kamu setuju dengan aturan di bawah."
            @error('rules_intro') aria-invalid="true" @enderror>{{ old('rules_intro', $server->rules_intro) }}</textarea>
        @error('rules_intro')
            <p class="admin-error">{{ $message }}</p>
        @else
            <p class="admin-hint">
                Tampil di bawah judul halaman.
                @if ($server->rules_updated_at)
                    Terakhir diubah {{ $server->rules_updated_at->locale('id')->translatedFormat('j F Y, H:i') }}.
                @endif
            </p>
        @enderror
        <div class="mt-4 flex justify-end">
            <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-white/5 px-3 py-2 text-sm font-semibold text-iron-100 transition hover:bg-white/10">
                <x-icon name="check" /> Simpan pengantar
            </button>
        </div>
    </form>

    @if ($sections->isEmpty())
        <div class="card mt-6 grid place-items-center px-6 py-16 text-center">
            <h2 class="font-display text-xl text-white">Belum ada bagian rules di {{ $adminServer->name }}</h2>
            <p class="mt-1 text-sm text-iron-400">Mulai dari bagian umum, misalnya "Umum" atau "Chat".</p>
            <a href="{{ route('admin.rules.create') }}" class="btn-block mt-5 bg-gold-400 text-sm text-ink-950">
                <x-icon name="plus" /> Tambah Bagian
            </a>
        </div>
    @else
        <ul class="mt-6 space-y-3">
            @foreach ($sections as $section)
                <li class="card flex flex-col gap-4 p-4 sm:flex-row sm:items-center">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="font-semibold text-white">{{ $section->title }}</p>
                            <span class="font-mono text-xs text-iron-500">#{{ $section->sort_order }}</span>
                            @unless ($section->is_active)
                                <span class="rounded-full bg-white/5 px-2.5 py-0.5 text-xs font-bold text-iron-400">Disembunyikan</span>
                            @endunless
                        </div>
                        <p class="mt-0.5 text-xs text-iron-400">
                            @if ($section->isRuleList())
                                {{ $section->type->label() }} · {{ count($section->ruleItems()) }} aturan
                            @else
                                {{ $section->type->label() }} · {{ \Illuminate\Support\Str::limit(\App\Models\NewsPost::excerptFrom((string) $section->body), 90) }}
                            @endif
                        </p>
                    </div>

                    <div class="flex shrink-0 justify-end gap-2">
                        <a href="{{ route('admin.rules.edit', $section) }}"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-white/5 px-3 py-2 text-xs font-semibold text-iron-100 transition hover:bg-white/10">
                            <x-icon name="pencil" /> Ubah
                        </a>
                        <form method="POST" action="{{ route('admin.rules.destroy', $section) }}" data-confirm="Hapus bagian {{ $section->title }} beserta semua aturannya?">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-red-500/10 px-3 py-2 text-xs font-semibold text-red-300 transition hover:bg-red-500/20">
                                <x-icon name="trash" /> Hapus
                            </button>
                        </form>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.admin>
