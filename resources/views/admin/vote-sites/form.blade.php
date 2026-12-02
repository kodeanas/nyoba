{{--
    Form tambah/ubah situs vote.
    @var \App\Models\VoteSite $voteSite
    @var string $action
    @var string $method  POST | PUT
    @var string $submitLabel
--}}
<form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="max-w-2xl space-y-6" novalidate>
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    <section class="card space-y-5 p-5 sm:p-6">
        <div>
            <label for="name" class="admin-label">Nama situs</label>
            <input id="name" name="name" type="text" value="{{ old('name', $voteSite->name) }}" maxlength="60" required class="admin-input" placeholder="mis. Minecraft-MP">
            @error('name') <p class="admin-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="vote_url" class="admin-label">Link vote</label>
            <input id="vote_url" name="vote_url" type="url" value="{{ old('vote_url', $voteSite->vote_url) }}" maxlength="500" required class="admin-input font-mono text-sm"
                placeholder="https://minecraft-mp.com/server/123456/vote/">
            <p class="admin-hint">Link halaman vote server kamu di situs itu. Pemain diarahkan ke link ini di tab baru.</p>
            @error('vote_url') <p class="admin-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="description" class="admin-label">Keterangan <span class="font-normal normal-case text-iron-500">(opsional)</span></label>
            <input id="description" name="description" type="text" value="{{ old('description', $voteSite->description) }}" maxlength="160" class="admin-input" placeholder="mis. Situs vote terbesar, wajib!">
            @error('description') <p class="admin-error">{{ $message }}</p> @enderror
        </div>

        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label for="cooldown_hours" class="admin-label">Bisa vote lagi setelah (jam)</label>
                <input id="cooldown_hours" name="cooldown_hours" type="number" min="1" max="720" step="1" required value="{{ old('cooldown_hours', $voteSite->cooldown_hours) }}" class="admin-input">
                <p class="admin-hint">Umumnya 24 jam. Cuma info untuk pemain.</p>
                @error('cooldown_hours') <p class="admin-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="sort_order" class="admin-label">Urutan</label>
                <input id="sort_order" name="sort_order" type="number" min="0" step="1" required value="{{ old('sort_order', $voteSite->sort_order) }}" class="admin-input">
                <p class="admin-hint">2 situs teratas juga tampil di beranda.</p>
                @error('sort_order') <p class="admin-error">{{ $message }}</p> @enderror
            </div>
        </div>

        @include('admin.settings.image-field', [
            'name' => 'logo',
            'label' => 'Logo situs (opsional)',
            'currentUrl' => $voteSite->logoUrl(),
            'hint' => 'Kotak, ±256 × 256 px, maks 1 MB. Kosong = huruf depan nama situs.',
            'resetName' => $voteSite->logo_path ? 'remove_logo' : null,
            'resetLabel' => 'Hapus logo',
            'previewClass' => 'size-20',
        ])

        <label class="flex cursor-pointer items-center justify-between gap-4 rounded-lg bg-white/5 px-4 py-3">
            <span>
                <span class="block text-sm font-semibold text-white">Aktif</span>
                <span class="block text-xs text-iron-400">Matikan untuk menyembunyikan situs dari halaman Vote.</span>
            </span>
            <input type="checkbox" name="is_active" value="1" class="peer sr-only" @checked(old('is_active', $voteSite->is_active))>
            <span class="relative h-6 w-11 shrink-0 rounded-full bg-ink-700 transition peer-checked:bg-emerald-500 peer-focus-visible:ring-2 peer-focus-visible:ring-gold-300 after:absolute after:top-0.5 after:left-0.5 after:size-5 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-5"></span>
        </label>
    </section>

    <div class="flex gap-3">
        <a href="{{ route('admin.vote-sites.index') }}" class="flex flex-1 items-center justify-center rounded-lg bg-white/5 px-4 py-2.5 text-sm font-semibold text-iron-200 transition hover:bg-white/10">Batal</a>
        <button type="submit" class="btn-block flex-2 whitespace-nowrap bg-gold-400 text-sm text-ink-950">
            <x-icon name="check" /> {{ $submitLabel }}
        </button>
    </div>
</form>
