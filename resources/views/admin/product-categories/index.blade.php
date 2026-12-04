<x-layouts.admin title="Kategori Produk" active="product-categories"
    description="Kategori di sidebar store {{ $adminServer->name }}. Urutan di sini = urutan tampil di store.">
    <x-slot:actions>
        <a href="{{ route('admin.product-categories.create') }}" class="btn-block bg-gold-400 text-sm text-ink-950">
            <x-icon name="plus" /> Tambah Kategori
        </a>
    </x-slot:actions>

    @if ($categories->isEmpty())
        <div class="card grid place-items-center px-6 py-16 text-center">
            <span class="grid size-14 place-items-center rounded-2xl bg-white/5 text-iron-300">
                <x-icon name="folder" class="size-7" />
            </span>
            <h2 class="mt-4 font-display text-xl text-white">Belum ada kategori di {{ $adminServer->name }}</h2>
            <p class="mt-1 text-sm text-iron-400">Tambahkan kategori pertama, misalnya Rank atau Balance.</p>
            <a href="{{ route('admin.product-categories.create') }}" class="btn-block mt-5 bg-gold-400 text-sm text-ink-950">
                <x-icon name="plus" /> Tambah Kategori
            </a>
        </div>
    @else
        <div class="card overflow-hidden">
            <table class="w-full text-left text-sm">
                <thead class="hidden border-b border-white/8 text-xs font-bold uppercase tracking-wider text-iron-500 md:table-header-group">
                    <tr>
                        <th scope="col" class="w-16 px-5 py-3 text-center">Urutan</th>
                        <th scope="col" class="px-5 py-3">Kategori</th>
                        <th scope="col" class="px-5 py-3">Tipe tampilan</th>
                        <th scope="col" class="px-5 py-3 text-center">Produk</th>
                        <th scope="col" class="px-5 py-3">Status</th>
                        <th scope="col" class="px-5 py-3 text-right"><span class="sr-only">Aksi</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-white/5">
                    @foreach ($categories as $category)
                        <tr class="grid grid-cols-[auto_1fr_auto] items-center gap-x-3 gap-y-2 px-4 py-4 transition hover:bg-white/3 md:table-row md:p-0">
                            <td class="hidden px-5 py-4 text-center font-mono text-iron-400 md:table-cell">{{ $category->sort_order }}</td>
                            <td class="col-span-2 md:col-span-1 md:px-5 md:py-4">
                                <div class="flex items-center gap-3">
                                    <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-gold-400/10 text-gold-300">
                                        <x-icon :name="$category->icon" class="size-5" />
                                    </span>
                                    <div class="min-w-0">
                                        <p class="truncate font-semibold text-white">{{ $category->name }}</p>
                                        <p class="truncate font-mono text-xs text-iron-500">/{{ $adminServer->slug }}/store/{{ $category->slug }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="col-span-3 flex flex-wrap items-center gap-2 md:table-cell md:px-5 md:py-4">
                                <span class="rounded-md bg-white/5 px-2 py-1 text-xs font-semibold text-iron-200">{{ $category->display_type->label() }}</span>
                                @if ($category->hasDurationOptions())
                                    <span class="inline-flex items-center gap-1 rounded-md bg-gold-400/10 px-2 py-1 text-xs font-semibold text-gold-200" title="Pilihan durasi">
                                        <x-icon name="clock" class="size-3.5" /> {{ $category->durationOptionsSummary() }}
                                    </span>
                                @endif
                                <span class="text-xs text-iron-400 md:hidden">· {{ $category->products_count }} produk</span>
                            </td>
                            <td class="hidden px-5 py-4 text-center font-semibold text-iron-200 md:table-cell">{{ $category->products_count }}</td>
                            <td class="row-start-1 col-start-3 md:px-5 md:py-4">
                                @if ($category->is_active)
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-500/15 px-2.5 py-1 text-xs font-bold text-emerald-400">
                                        <span class="size-1.5 rounded-full bg-emerald-400"></span> Tampil
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-white/5 px-2.5 py-1 text-xs font-bold text-iron-400">
                                        <span class="size-1.5 rounded-full bg-iron-500"></span> Disembunyikan
                                    </span>
                                @endif
                            </td>
                            <td class="col-span-3 md:px-5 md:py-4">
                                <div class="flex justify-end gap-2">
                                    <a href="{{ route('admin.product-categories.edit', $category) }}"
                                        class="inline-flex items-center gap-1.5 rounded-lg bg-white/5 px-3 py-2 text-xs font-semibold text-iron-100 transition hover:bg-white/10">
                                        <x-icon name="pencil" /> Ubah
                                    </a>
                                    <form method="POST" action="{{ route('admin.product-categories.destroy', $category) }}"
                                        data-confirm="Hapus kategori {{ $category->name }}?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" @disabled($category->products_count > 0)
                                            title="{{ $category->products_count > 0 ? 'Masih ada produk di kategori ini' : 'Hapus kategori' }}"
                                            class="inline-flex items-center gap-1.5 rounded-lg bg-red-500/10 px-3 py-2 text-xs font-semibold text-red-300 transition hover:bg-red-500/20 disabled:cursor-not-allowed disabled:opacity-40">
                                            <x-icon name="trash" /> Hapus
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="mt-3 text-xs text-iron-500">Kategori yang masih punya produk tidak bisa dihapus. Sembunyikan saja lewat tombol Ubah.</p>
    @endif
</x-layouts.admin>
