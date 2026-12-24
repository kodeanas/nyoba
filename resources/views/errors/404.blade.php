{{-- Halaman tidak ditemukan. Memakai layout publik supaya navbar & footer tetap ada. --}}
<x-layouts.app :title="'Halaman Tidak Ditemukan — '.\App\Models\Server::current()?->name" active="">
    <section class="mx-auto flex min-h-[60vh] max-w-xl flex-col items-center justify-center px-4 py-20 text-center">
        <p class="font-pixel text-8xl font-bold leading-none text-gold-400 [text-shadow:6px_6px_0_rgb(0_0_0/0.45)] sm:text-9xl">404</p>
        <h1 class="mt-4 font-display text-3xl text-white">Halaman tidak ditemukan</h1>
        <p class="mt-3 text-iron-300">Sepertinya kamu tersesat. Halaman yang kamu cari sudah dipindah, dihapus, atau alamatnya salah ketik.</p>

        <div class="mt-8 flex flex-wrap justify-center gap-3">
            <a href="{{ route('server.home') }}" class="btn-block bg-gold-400 text-ink-950">
                <x-icon name="home" /> Ke Beranda
            </a>
            <a href="{{ route('server.store') }}" class="flex items-center gap-2 rounded-lg border border-white/10 bg-white/5 px-5 py-2.5 font-semibold text-iron-100 transition hover:border-gold-400 hover:bg-white/10">
                <x-icon name="basket" /> Buka Store
            </a>
        </div>
    </section>
</x-layouts.app>
