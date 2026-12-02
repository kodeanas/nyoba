{{--
    Halaman Rules EvertaleMC. MASIH STATIS & DUMMY — isi aturan nanti dipindah ke admin.
--}}
@php
    /** @var list<array{id: string, title: string, rules: list<array{0: string, 1: string|null}>}> $sections  [aturan, sanksi] */
    $sections = [
        [
            'id' => 'umum', 'title' => 'Umum',
            'rules' => [
                ['Hormati pemain lain dan staff. SARA, pelecehan, dan ancaman tidak ditoleransi.', 'Ban 7 hari sampai permanen'],
                ['Akun alt boleh, tapi jangan dipakai untuk menghindari hukuman.', 'Ban semua akun'],
                ['Keputusan staff final. Kalau keberatan, ajukan banding, jangan ribut di chat.', 'Peringatan'],
                ['Jangan menyamar jadi staff atau YouTuber partner.', 'Mute 1 hari'],
            ],
        ],
        [
            'id' => 'chat', 'title' => 'Chat',
            'rules' => [
                ['Jangan spam, flood, atau full caps.', 'Mute 30 menit'],
                ['Jaga omongan. Kata kasar berlebihan dan konten 18+ dilarang.', 'Mute 6 jam'],
                ['Dilarang promosi server lain atau kirim link aneh.', 'Ban 3 hari'],
                ['Jangan sebar data pribadi orang lain.', 'Ban permanen'],
            ],
        ],
        [
            'id' => 'gameplay', 'title' => 'Gameplay & PvP',
            'rules' => [
                ['PvP cuma di world atau area yang memang PvP.', 'Jail 30 menit'],
                ['Spawn kill, trap di spawn, dan combat log dilarang.', 'Jail 1 jam'],
                ['Nemu bug atau cara dupe? Lapor ke staff, jangan dipakai. Yang lapor dapat hadiah.', 'Ban 7 hari + reset item'],
                ['AFK farm boleh, macro dan auto-clicker tidak.', 'Kick'],
            ],
        ],
        [
            'id' => 'bangunan', 'title' => 'Bangunan & Claim',
            'rules' => [
                ['Griefing, ngambil barang dari claim orang, atau ngerusak bangunan orang dilarang.', 'Ban 3 hari + rollback'],
                ['Bangunan berbau SARA atau 18+ akan dihapus.', 'Ban 1 hari'],
                ['Redstone clock dan farm mob raksasa bikin lag. Secukupnya saja.', 'Mesin dihapus'],
                ['Claim yang ditinggal lebih dari 30 hari bisa dihapus staff.', null],
            ],
        ],
        [
            'id' => 'cheat', 'title' => 'Cheat & Mod',
            'rules' => [
                ['Hacked client apa pun (killaura, fly, x-ray, ESP, dll).', 'Ban permanen'],
                ['Resource pack x-ray juga termasuk cheat.', 'Ban 14 hari'],
                ['Menolak screenshare dari staff dianggap pakai cheat.', 'Ban permanen'],
            ],
        ],
        [
            'id' => 'ekonomi', 'title' => 'Trading & Store',
            'rules' => [
                ['Scam saat trading. Simpan screenshot chat kalau mau lapor.', 'Ban 7 hari + ganti rugi'],
                ['Jual-beli item, akun, atau Coin pakai uang asli di luar store resmi.', 'Ban permanen'],
                ['Pembelian di store tidak bisa di-refund, kecuali pesanan ditolak admin.', null],
                ['Chargeback atau membatalkan pembayaran sepihak.', 'Ban permanen'],
            ],
        ],
    ];

    $allowedMods = ['OptiFine, Sodium, Iris', 'Minimap tanpa radar mob/pemain', 'Shader dan resource pack biasa', 'Replay Mod'];
    $forbiddenMods = ['Hacked client', 'X-ray (mod maupun texture)', 'Auto-clicker, macro', 'Freecam, Baritone'];

    $discordUrl = \App\Models\Setting::get(\App\Models\Setting::SOCIAL_DISCORD_URL);
@endphp

<x-layouts.app title="Rules — EvertaleMC" active="rules">
    <div class="mx-auto max-w-5xl px-4 pt-8 pb-20">
        <header class="max-w-2xl">
            <h1 class="font-display text-4xl text-white sm:text-5xl">Rules</h1>
            <p class="mt-3 text-iron-300">
                Main di EvertaleMC berarti kamu setuju dengan aturan di bawah. Aturan bisa berubah sewaktu-waktu,
                dan staff boleh menindak hal yang belum tertulis kalau jelas merugikan pemain lain.
            </p>
            <p class="mt-2 text-sm text-iron-500">Terakhir diubah 1 Desember 2026</p>
        </header>

        <div class="mt-10 grid gap-10 lg:grid-cols-[11rem_1fr] lg:gap-14">
            <nav class="hidden lg:block" aria-label="Daftar isi">
                <ol class="sticky top-6 space-y-1.5 border-l border-white/10 text-sm">
                    @foreach ($sections as $section)
                        <li><a href="#{{ $section['id'] }}" class="-ml-px block border-l border-transparent pl-4 text-iron-400 hover:border-gold-400 hover:text-white">{{ $section['title'] }}</a></li>
                    @endforeach
                    <li><a href="#sanksi" class="-ml-px block border-l border-transparent pl-4 text-iron-400 hover:border-gold-400 hover:text-white">Sanksi</a></li>
                    <li><a href="#mod" class="-ml-px block border-l border-transparent pl-4 text-iron-400 hover:border-gold-400 hover:text-white">Mod</a></li>
                    <li><a href="#banding" class="-ml-px block border-l border-transparent pl-4 text-iron-400 hover:border-gold-400 hover:text-white">Lapor & banding</a></li>
                </ol>
            </nav>

            <div class="min-w-0 max-w-3xl space-y-14">
                @foreach ($sections as $section)
                    @php $sectionNumber = $loop->iteration; @endphp
                    <section id="{{ $section['id'] }}" class="scroll-mt-6">
                        <h2 class="flex items-baseline gap-3 border-b border-white/10 pb-3 font-display text-2xl text-white sm:text-3xl">
                            <span class="font-mono text-base text-gold-400">{{ str_pad((string) $sectionNumber, 2, '0', STR_PAD_LEFT) }}</span>
                            {{ $section['title'] }}
                        </h2>
                        <ol class="mt-2">
                            @foreach ($section['rules'] as [$rule, $punishment])
                                <li class="grid grid-cols-[2.25rem_1fr] gap-x-3 py-3">
                                    <span class="font-mono text-sm text-iron-500">{{ $sectionNumber }}.{{ $loop->iteration }}</span>
                                    <div>
                                        <p class="text-iron-100">{{ $rule }}</p>
                                        @if ($punishment)
                                            <p @class([
                                                'mt-1 text-sm',
                                                'text-red-300' => str_contains($punishment, 'permanen'),
                                                'text-iron-500' => ! str_contains($punishment, 'permanen'),
                                            ])>Sanksi: {{ $punishment }}</p>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    </section>
                @endforeach

                <section id="sanksi" class="scroll-mt-6">
                    <h2 class="border-b border-white/10 pb-3 font-display text-2xl text-white sm:text-3xl">Sanksi berulang</h2>
                    <p class="mt-4 text-iron-300">
                        Sanksi di atas berlaku untuk pelanggaran pertama. Kalau diulang, sanksinya naik satu tingkat:
                        peringatan, lalu mute atau jail, lalu ban sementara, sampai ban permanen.
                        Pelanggaran berat bisa langsung ban tanpa peringatan.
                    </p>
                </section>

                <section id="mod" class="scroll-mt-6">
                    <h2 class="border-b border-white/10 pb-3 font-display text-2xl text-white sm:text-3xl">Mod yang boleh & tidak</h2>
                    <div class="mt-4 grid gap-6 sm:grid-cols-2">
                        <div>
                            <p class="text-sm font-semibold text-emerald-400">Boleh</p>
                            <ul class="mt-2 space-y-1.5 text-iron-200">
                                @foreach ($allowedMods as $mod)
                                    <li>{{ $mod }}</li>
                                @endforeach
                            </ul>
                        </div>
                        <div>
                            <p class="text-sm font-semibold text-red-400">Tidak boleh</p>
                            <ul class="mt-2 space-y-1.5 text-iron-200">
                                @foreach ($forbiddenMods as $mod)
                                    <li>{{ $mod }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                    <p class="mt-4 text-sm text-iron-500">Ragu soal mod lain? Tanya staff dulu sebelum dipakai.</p>
                </section>

                <section id="banding" class="scroll-mt-6">
                    <h2 class="border-b border-white/10 pb-3 font-display text-2xl text-white sm:text-3xl">Lapor & banding</h2>
                    <p class="mt-4 text-iron-300">
                        Lihat pemain melanggar? Ketik <code class="rounded bg-white/10 px-1.5 py-0.5 font-mono text-sm text-gold-300">/report &lt;nickname&gt; &lt;alasan&gt;</code>
                        di game, atau buat tiket di Discord dengan bukti screenshot atau video.
                    </p>
                    <p class="mt-3 text-iron-300">
                        Merasa dihukum tidak adil? Buka tiket banding di
                        @if ($discordUrl)
                            <a href="{{ $discordUrl }}" target="_blank" rel="noopener" class="font-semibold text-gold-300 underline underline-offset-4 hover:text-gold-200">Discord</a>.
                        @else
                            Discord.
                        @endif
                        Tulis nickname, kapan kejadiannya, dan alasanmu. Banding dibalas paling lama 3 hari.
                    </p>
                </section>
            </div>
        </div>
    </div>
</x-layouts.app>
