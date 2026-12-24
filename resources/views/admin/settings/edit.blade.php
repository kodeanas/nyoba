{{--
    Global Setting (berlaku untuk semua server), dibagi per tab. Tiap tab punya form sendiri.
    @var string $tab
    @var array<string, string> $tabs
    @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\Server> $servers
    @var string|null $whatsappAdminNumber  format 62…
    @var list<string> $staffNicknames
    @var list<string> $bannedWords
    @var list<\App\PaymentGateway> $gateways
    @var \App\PaymentGateway $activeGateway
--}}
@php
    use App\Models\Setting;

    $tabIcons = ['tampilan' => 'image', 'server' => 'grid', 'sosial' => 'share', 'pembayaran' => 'coins', 'maintenance' => 'construction', 'legal' => 'shield', 'lainnya' => 'settings'];
    $openServer = old('server_slug', $servers->first()?->slug);
@endphp

<x-layouts.admin title="Global Setting" active="settings" description="Pengaturan umum website, berlaku untuk semua server.">
    <nav aria-label="Bagian pengaturan" class="-mx-4 mb-6 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:px-0">
        @foreach ($tabs as $tabKey => $tabLabel)
            <a href="{{ route('admin.settings', ['tab' => $tabKey]) }}" @if ($tabKey === $tab) aria-current="page" @endif
                @class([
                    'inline-flex shrink-0 items-center gap-2 rounded-full border px-3.5 py-1.5 text-sm font-semibold transition',
                    'border-gold-400 bg-gold-400/10 text-gold-200' => $tabKey === $tab,
                    'border-white/10 text-iron-300 hover:border-white/25 hover:text-white' => $tabKey !== $tab,
                ])>
                <x-icon :name="$tabIcons[$tabKey]" /> {{ $tabLabel }}
            </a>
        @endforeach
    </nav>

    @if ($tab === 'tampilan')
        {{-- ============ LOGO & TEKS ============ --}}
        <form method="POST" action="{{ route('admin.settings.update') }}" enctype="multipart/form-data" class="max-w-3xl space-y-6" novalidate>
            @csrf
            @method('PUT')
            <input type="hidden" name="tab" value="tampilan">

            <section class="card space-y-6 p-5 sm:p-6">
                <div>
                    <h2 class="font-display text-xl text-white">Logo network</h2>
                    <p class="mt-1 text-sm text-iron-400">Dipakai di semua server.</p>
                </div>

                @include('admin.settings.image-field', [
                    'name' => 'network_logo',
                    'label' => 'Logo utama (halaman pilih server)',
                    'currentUrl' => Setting::imageUrl(Setting::NETWORK_LOGO),
                    'hint' => 'PNG latar transparan, lebar ±1600 px (rasio ±5:2), maks 2 MB.',
                    'resetName' => 'reset_network_logo',
                    'previewClass' => 'h-24 w-60',
                ])

                @include('admin.settings.image-field', [
                    'name' => 'network_icon',
                    'label' => 'Logo kecil (navbar, ikon tab browser, panel admin)',
                    'currentUrl' => Setting::imageUrl(Setting::NETWORK_ICON),
                    'hint' => 'PNG latar transparan, ±512 × 512 px (kotak atau sedikit melebar), maks 2 MB.',
                    'resetName' => 'reset_network_icon',
                    'previewClass' => 'size-24',
                ])
            </section>

            <section class="card space-y-5 p-5 sm:p-6">
                <div>
                    <h2 class="font-display text-xl text-white">Halaman pilih server</h2>
                    <p class="mt-1 text-sm text-iron-400">Teks di bawah logo pada halaman utama (root) website.</p>
                </div>

                <div>
                    <label for="landing_title" class="admin-label">Judul</label>
                    <input id="landing_title" name="landing_title" type="text" maxlength="80" required class="admin-input"
                        value="{{ old('landing_title', Setting::get(Setting::LANDING_TITLE)) }}" @error('landing_title') aria-invalid="true" @enderror>
                    @error('landing_title') <p class="admin-error">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="landing_subtitle" class="admin-label">Subjudul <span class="font-normal normal-case tracking-normal text-iron-500">(opsional)</span></label>
                    <input id="landing_subtitle" name="landing_subtitle" type="text" maxlength="160" class="admin-input"
                        value="{{ old('landing_subtitle', Setting::get(Setting::LANDING_SUBTITLE)) }}" @error('landing_subtitle') aria-invalid="true" @enderror>
                    @error('landing_subtitle') <p class="admin-error">{{ $message }}</p> @enderror
                </div>
            </section>

            <button type="submit" class="btn-block bg-gold-400 px-6 text-sm text-ink-950"><x-icon name="check" /> Simpan</button>
        </form>
    @elseif ($tab === 'server')
        {{-- ============ SERVER ============ --}}
        <p class="mb-4 max-w-3xl text-sm text-iron-400">Nama, logo, dan teks tiap server. Tampil di halaman pilih server, beranda server (tagline), dan footer (deskripsi).</p>

        <div class="max-w-3xl space-y-3">
            @foreach ($servers as $server)
                <details id="server-{{ $server->slug }}" class="card group scroll-mt-6 overflow-hidden" @if ($openServer === $server->slug) open @endif>
                    <summary class="flex cursor-pointer list-none items-center gap-4 p-4 hover:bg-white/3 sm:p-5">
                        <span class="grid h-12 w-24 shrink-0 place-items-center">
                            @if ($server->logoUrl())
                                <img src="{{ $server->logoUrl() }}" alt="" class="max-h-full max-w-full object-contain">
                            @endif
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block font-semibold text-white">{{ $server->name }}</span>
                            <span class="block truncate text-xs text-iron-400">{{ $server->tagline ?: 'Belum ada tagline' }}</span>
                        </span>
                        @if ($server->is_maintenance)
                            <span class="rounded-full bg-gold-400/15 px-2.5 py-1 text-xs font-bold text-gold-200">Maintenance</span>
                        @endif
                        @if ($server->is_hidden)
                            <span class="rounded-full bg-red-500/15 px-2.5 py-1 text-xs font-bold text-red-300">Disembunyikan</span>
                        @elseif ($server->is_coming_soon)
                            <span class="rounded-full bg-white/10 px-2.5 py-1 text-xs font-bold text-iron-300">Coming Soon</span>
                        @else
                            <span class="rounded-full bg-emerald-500/15 px-2.5 py-1 text-xs font-bold text-emerald-400">Aktif</span>
                        @endif
                        <x-icon name="chevron-down" class="size-5 text-iron-400 transition group-open:rotate-180" />
                    </summary>

                    @php $isOldInput = old('server_slug') === $server->slug; @endphp
                    <form method="POST" action="{{ route('admin.settings.servers.update', $server) }}" enctype="multipart/form-data"
                        class="space-y-5 border-t border-white/8 p-5 sm:p-6" novalidate>
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="server_slug" value="{{ $server->slug }}">

                        @include('admin.settings.image-field', [
                            'name' => 'logo',
                            'label' => 'Logo server',
                            'currentUrl' => $server->logoUrl(),
                            'hint' => 'PNG latar transparan, lebar ±1200 px (rasio ±5:2), maks 2 MB.',
                            'previewClass' => 'h-24 w-60',
                        ])

                        <div class="grid gap-5 sm:grid-cols-2">
                            @foreach ([
                                ['name', 'Nama server', 'text', 40, 'EvertaleMC'],
                                ['modes', 'Mode permainan', 'text', 60, 'Survival · Skyblock'],
                                ['address', 'Alamat server (IP)', 'text', 100, 'play.evertalemc.net'],
                                ['bedrock_port', 'Port Bedrock', 'number', null, '19132'],
                                ['versions', 'Versi yang didukung', 'text', 40, '1.20 – 1.21.x'],
                            ] as [$field, $fieldLabel, $type, $maxLength, $placeholder])
                                @php $inputId = "{$server->slug}_{$field}"; @endphp
                                <div>
                                    <label for="{{ $inputId }}" class="admin-label">{{ $fieldLabel }}</label>
                                    <input id="{{ $inputId }}" name="{{ $field }}" type="{{ $type }}" @if ($maxLength) maxlength="{{ $maxLength }}" @endif
                                        @if ($type === 'number') min="1" max="65535" @endif placeholder="{{ $placeholder }}"
                                        value="{{ $isOldInput ? old($field) : $server->{$field} }}"
                                        @class(['admin-input', 'font-mono' => in_array($field, ['address', 'bedrock_port'], true)])
                                        @if ($isOldInput && $errors->has($field)) aria-invalid="true" @endif>
                                    @if ($isOldInput) @error($field) <p class="admin-error">{{ $message }}</p> @enderror @endif
                                </div>
                            @endforeach
                        </div>

                        @foreach ([
                            ['tagline', 'Tagline (judul besar di beranda server)', 120, 1, 'Main bareng dari HP, PC, atau konsol.'],
                            ['subtitle', 'Subjudul beranda', 200, 2, 'Server Minecraft Java & Bedrock Indonesia…'],
                            ['description', 'Deskripsi (footer)', 500, 3, 'EvertaleMC adalah server Minecraft…'],
                        ] as [$field, $fieldLabel, $maxLength, $rows, $placeholder])
                            @php $inputId = "{$server->slug}_{$field}"; @endphp
                            <div>
                                <label for="{{ $inputId }}" class="admin-label">{{ $fieldLabel }}</label>
                                <textarea id="{{ $inputId }}" name="{{ $field }}" rows="{{ $rows }}" maxlength="{{ $maxLength }}" placeholder="{{ $placeholder }}"
                                    class="admin-input resize-y" @if ($isOldInput && $errors->has($field)) aria-invalid="true" @endif>{{ $isOldInput ? old($field) : $server->{$field} }}</textarea>
                                @if ($isOldInput) @error($field) <p class="admin-error">{{ $message }}</p> @enderror @endif
                            </div>
                        @endforeach

                        {{-- Tampilan website server (App\ServerTheme + background hero). Kosong = tampilan bawaan Evertale. --}}
                        <fieldset class="space-y-5 rounded-lg border border-white/8 p-4 sm:p-5">
                            <legend class="px-1 font-display text-lg text-white">Tampilan website {{ $server->name }}</legend>

                            <div>
                                <label for="{{ $server->slug }}_theme_color" class="admin-label">Warna utama</label>
                                <div class="mt-1 flex flex-wrap items-center gap-3">
                                    <input id="{{ $server->slug }}_theme_color" name="theme_color" type="color" list="{{ $server->slug }}_theme_presets"
                                        value="{{ $isOldInput ? old('theme_color') : ($server->theme_color ?? \App\ServerTheme::DEFAULT_COLOR) }}"
                                        class="h-10 w-16 cursor-pointer rounded-lg border border-white/10 bg-ink-950 p-1">
                                    <datalist id="{{ $server->slug }}_theme_presets">
                                        @foreach (\App\ServerTheme::PRESETS as $presetLabel => $presetColor)
                                            <option value="{{ $presetColor }}">{{ $presetLabel }}</option>
                                        @endforeach
                                    </datalist>
                                    <label class="flex cursor-pointer items-center gap-2 text-xs text-iron-300">
                                        <input type="checkbox" name="theme_color_reset" value="1" class="size-4 rounded border-white/20 bg-ink-950 accent-gold-400">
                                        Pakai warna bawaan (emas)
                                    </label>
                                </div>
                                <p class="admin-hint">Dipakai tombol, menu aktif, harga, dan link di website server ini; latar gelapnya ikut sedikit berwarna. Warna yang terlalu gelap/pucat disesuaikan otomatis supaya teks tetap terbaca.</p>
                                @if ($isOldInput) @error('theme_color') <p class="admin-error">{{ $message }}</p> @enderror @endif
                            </div>

                            @include('admin.settings.image-field', [
                                'name' => 'icon',
                                'label' => 'Ikon kecil (navbar & favicon)',
                                'currentUrl' => $server->iconUrl(),
                                'hint' => 'PNG latar transparan, ±256×128 px, maks 1 MB. Kosong = ikon network.',
                                'resetName' => 'icon_reset',
                                'resetLabel' => 'Pakai ikon network',
                                'previewClass' => 'h-16 w-32',
                            ])

                            @include('admin.settings.image-field', [
                                'name' => 'hero_image',
                                'label' => 'Background hero (gambar)',
                                'currentUrl' => $server->heroImageUrl(),
                                'hint' => 'Screenshot server, landscape 1920×1080, maks 4 MB. Juga dipakai sebagai gambar awal sebelum video diputar.',
                                'resetName' => 'hero_image_reset',
                                'resetLabel' => 'Hapus gambar',
                                'previewClass' => 'h-24 w-44',
                            ])

                            <div>
                                <span class="admin-label">Background hero (video, opsional)</span>
                                <div class="mt-2 flex flex-wrap items-center gap-3">
                                    <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg bg-white/5 px-3 py-2 text-sm font-semibold text-iron-100 transition hover:bg-white/10 has-focus-visible:ring-2 has-focus-visible:ring-gold-300">
                                        <x-icon name="play" /> Pilih video
                                        <input name="hero_video" type="file" accept="video/mp4,video/webm" class="sr-only">
                                    </label>
                                    @if ($server->heroVideoUrl())
                                        <a href="{{ $server->heroVideoUrl() }}" target="_blank" rel="noopener" class="text-sm text-gold-300 hover:text-gold-200">Lihat video sekarang</a>
                                        <label class="flex cursor-pointer items-center gap-2 text-xs text-iron-300">
                                            <input type="checkbox" name="hero_video_reset" value="1" class="size-4 rounded border-white/20 bg-ink-950 accent-gold-400">
                                            Hapus video
                                        </label>
                                    @endif
                                </div>
                                <p class="admin-hint">MP4/WebM tanpa suara, 10–20 detik berulang, maks 10 MB. Kalau gambar & video sama-sama kosong, dipakai video bawaan Evertale.</p>
                                @if ($isOldInput) @error('hero_video') <p class="admin-error">{{ $message }}</p> @enderror @endif
                            </div>

                            <div class="max-w-xs">
                                <label for="{{ $server->slug }}_hero_overlay" class="admin-label">Kegelapan overlay hero</label>
                                <div class="relative">
                                    <input id="{{ $server->slug }}_hero_overlay" name="hero_overlay" type="number" min="0" max="90" step="5" class="admin-input pr-10"
                                        value="{{ $isOldInput ? old('hero_overlay') : $server->hero_overlay }}" @if ($isOldInput && $errors->has('hero_overlay')) aria-invalid="true" @endif>
                                    <span class="pointer-events-none absolute inset-y-0 right-3 grid place-items-center text-sm text-iron-400">%</span>
                                </div>
                                <p class="admin-hint">0 = background terlihat jelas, 90 = hampir hitam. Naikkan kalau tulisan di hero susah dibaca. Bawaan 55.</p>
                                @if ($isOldInput) @error('hero_overlay') <p class="admin-error">{{ $message }}</p> @enderror @endif
                            </div>
                        </fieldset>

                        <label class="flex cursor-pointer items-center justify-between gap-4 rounded-lg bg-white/5 px-4 py-3">
                            <span>
                                <span class="block text-sm font-semibold text-white">Coming Soon</span>
                                <span class="block text-xs text-iron-400">Kartu di halaman pilih server tidak bisa diklik.</span>
                            </span>
                            <input type="checkbox" name="is_coming_soon" value="1" class="peer sr-only" @checked($isOldInput ? old('is_coming_soon') : $server->is_coming_soon)>
                            <span class="relative h-6 w-11 shrink-0 rounded-full bg-ink-700 transition peer-checked:bg-gold-400 peer-focus-visible:ring-2 peer-focus-visible:ring-gold-300 after:absolute after:top-0.5 after:left-0.5 after:size-5 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-5"></span>
                        </label>

                        <label class="flex cursor-pointer items-center justify-between gap-4 rounded-lg bg-white/5 px-4 py-3">
                            <span>
                                <span class="block text-sm font-semibold text-white">Sembunyikan</span>
                                <span class="block text-xs text-iron-400">Server tidak tampil sama sekali di halaman pilih server.</span>
                            </span>
                            <input type="checkbox" name="is_hidden" value="1" class="peer sr-only" @checked($isOldInput ? old('is_hidden') : $server->is_hidden)>
                            <span class="relative h-6 w-11 shrink-0 rounded-full bg-ink-700 transition peer-checked:bg-gold-400 peer-focus-visible:ring-2 peer-focus-visible:ring-gold-300 after:absolute after:top-0.5 after:left-0.5 after:size-5 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-5"></span>
                        </label>

                        <div class="space-y-4 rounded-lg bg-white/5 px-4 py-3">
                            <label class="flex cursor-pointer items-center justify-between gap-4">
                                <span>
                                    <span class="block text-sm font-semibold text-white">Maintenance</span>
                                    <span class="block text-xs text-iron-400">Halaman publik {{ $server->name }} diganti halaman maintenance. Pesanan & pembayaran yang berjalan tetap aman. Kamu (admin login) tetap melihat website.</span>
                                </span>
                                <input type="checkbox" name="is_maintenance" value="1" class="peer sr-only" @checked($isOldInput ? old('is_maintenance') : $server->is_maintenance)>
                                <span class="relative h-6 w-11 shrink-0 rounded-full bg-ink-700 transition peer-checked:bg-gold-400 peer-focus-visible:ring-2 peer-focus-visible:ring-gold-300 after:absolute after:top-0.5 after:left-0.5 after:size-5 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-5"></span>
                            </label>
                            <div class="grid gap-4 sm:grid-cols-[1fr_14rem]">
                                <div>
                                    <label for="maintenance_message_{{ $server->slug }}" class="admin-label">Pesan (opsional)</label>
                                    <textarea id="maintenance_message_{{ $server->slug }}" name="maintenance_message" rows="2" maxlength="300" class="admin-input"
                                        placeholder="mis. Kami sedang update Season 4. Sampai jumpa sebentar lagi!" @if ($isOldInput) @error('maintenance_message') aria-invalid="true" @enderror @endif>{{ $isOldInput ? old('maintenance_message') : $server->maintenance_message }}</textarea>
                                    @if ($isOldInput) @error('maintenance_message') <p class="admin-error">{{ $message }}</p> @enderror @endif
                                </div>
                                <div>
                                    <label for="maintenance_until_{{ $server->slug }}" class="admin-label">Perkiraan selesai (opsional)</label>
                                    <input id="maintenance_until_{{ $server->slug }}" name="maintenance_until" type="text" maxlength="60" class="admin-input"
                                        value="{{ $isOldInput ? old('maintenance_until') : $server->maintenance_until }}" placeholder="mis. 20:00 WIB">
                                    @if ($isOldInput) @error('maintenance_until') <p class="admin-error">{{ $message }}</p> @enderror @endif
                                </div>
                            </div>
                        </div>

                        <button type="submit" class="btn-block bg-gold-400 px-6 text-sm text-ink-950"><x-icon name="check" /> Simpan {{ $server->name }}</button>
                    </form>
                </details>
            @endforeach
        </div>
    @elseif ($tab === 'sosial')
        {{-- ============ SOSIAL MEDIA ============ --}}
        <form method="POST" action="{{ route('admin.settings.update') }}" class="max-w-3xl space-y-6" novalidate>
            @csrf
            @method('PUT')
            <input type="hidden" name="tab" value="sosial">

            <section class="card space-y-5 p-5 sm:p-6">
                <div>
                    <h2 class="font-display text-xl text-white">Sosial media</h2>
                    <p class="mt-1 text-sm text-iron-400">Satu untuk semua server. Tampil di footer; Discord juga di beranda, header store, dan halaman pilih server. Kosongkan untuk menyembunyikan.</p>
                </div>

                <div class="grid gap-5 sm:grid-cols-[1fr_14rem]">
                    <div>
                        <label for="social_discord_url" class="admin-label flex items-center gap-1.5"><x-icon name="discord" /> Link Discord</label>
                        <input id="social_discord_url" name="social_discord_url" type="url" maxlength="255" class="admin-input font-mono" placeholder="https://discord.gg/…"
                            value="{{ old('social_discord_url', Setting::get(Setting::SOCIAL_DISCORD_URL)) }}" @error('social_discord_url') aria-invalid="true" @enderror>
                        @error('social_discord_url') <p class="admin-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="social_discord_label" class="admin-label">Teks singkat</label>
                        <input id="social_discord_label" name="social_discord_label" type="text" maxlength="40" class="admin-input font-mono" placeholder="dsc.gg/evertale"
                            value="{{ old('social_discord_label', Setting::get(Setting::SOCIAL_DISCORD_LABEL)) }}" @error('social_discord_label') aria-invalid="true" @enderror>
                        @error('social_discord_label')
                            <p class="admin-error">{{ $message }}</p>
                        @else
                            <p class="admin-hint">Tampil di bawah jumlah online.</p>
                        @enderror
                    </div>
                </div>

                @foreach ([
                    ['social_tiktok_url', 'tiktok', 'TikTok', 'https://www.tiktok.com/@…', Setting::SOCIAL_TIKTOK_URL],
                    ['social_youtube_url', 'youtube', 'YouTube', 'https://www.youtube.com/@…', Setting::SOCIAL_YOUTUBE_URL],
                    ['social_instagram_url', 'instagram', 'Instagram', 'https://www.instagram.com/…', Setting::SOCIAL_INSTAGRAM_URL],
                ] as [$field, $icon, $socialLabel, $placeholder, $key])
                    <div>
                        <label for="{{ $field }}" class="admin-label flex items-center gap-1.5"><x-icon :name="$icon" /> Link {{ $socialLabel }}</label>
                        <input id="{{ $field }}" name="{{ $field }}" type="url" maxlength="255" class="admin-input font-mono" placeholder="{{ $placeholder }}"
                            value="{{ old($field, Setting::get($key)) }}" @error($field) aria-invalid="true" @enderror>
                        @error($field) <p class="admin-error">{{ $message }}</p> @enderror
                    </div>
                @endforeach
            </section>

            <button type="submit" class="btn-block bg-gold-400 px-6 text-sm text-ink-950"><x-icon name="check" /> Simpan</button>
        </form>
    @elseif ($tab === 'pembayaran')
        {{-- ============ PEMBAYARAN ============ --}}
        <form method="POST" action="{{ route('admin.settings.update') }}" class="max-w-3xl space-y-6" novalidate>
            @csrf
            @method('PUT')
            <input type="hidden" name="tab" value="pembayaran">

            <section class="card space-y-5 p-5 sm:p-6">
                <div>
                    <h2 class="font-display text-xl text-white">Penyedia pembayaran</h2>
                    <p class="mt-1 text-sm text-iron-400">Dipakai untuk pesanan baru. Pesanan yang sudah dibuat tetap dicek ke penyedia tempat ia dibuat.</p>
                </div>

                <fieldset class="space-y-3">
                    <legend class="sr-only">Pilih penyedia pembayaran</legend>
                    @foreach ($gateways as $gateway)
                        @php $isConfigured = $gateway->isConfigured(); @endphp
                        <div class="rounded-xl border border-white/10 p-4 has-checked:border-gold-400 has-checked:bg-gold-400/5">
                            <label class="flex cursor-pointer items-start gap-3">
                                <input type="radio" name="payment_gateway" value="{{ $gateway->value }}" class="mt-1 accent-gold-400"
                                    @checked(old('payment_gateway', $activeGateway->value) === $gateway->value)>
                                <span class="min-w-0 flex-1">
                                    <span class="flex flex-wrap items-center gap-2">
                                        <span class="font-semibold text-white">{{ $gateway->label() }}</span>
                                        @if ($isConfigured)
                                            <span @class(['rounded-full px-2.5 py-0.5 text-xs font-bold', 'bg-emerald-500/15 text-emerald-400' => $gateway->isProduction(), 'bg-frost-400/15 text-frost-300' => ! $gateway->isProduction()])>
                                                {{ $gateway->isProduction() ? 'Production' : 'Sandbox (uji coba)' }}
                                            </span>
                                        @else
                                            <span class="rounded-full bg-red-500/15 px-2.5 py-0.5 text-xs font-bold text-red-300">Kunci belum diisi</span>
                                        @endif
                                    </span>
                                    <span class="mt-1 block text-sm text-iron-400">
                                        @if ($gateway === \App\PaymentGateway::Tripay)
                                            QR tampil langsung di halaman pesanan. Atur biaya QRIS <span class="text-iron-200">ditanggung merchant</span> di dashboard Tripay supaya pemain bayar pas sesuai harga.
                                        @else
                                            QRIS lewat popup Midtrans Snap.
                                        @endif
                                    </span>
                                </span>
                            </label>

                            <div class="mt-3 border-t border-white/5 pt-3 sm:ml-7">
                                <p class="text-xs text-iron-400">{{ $gateway->callbackSettingHint() }}:</p>
                                <div class="mt-1.5 flex items-center gap-2">
                                    <code class="min-w-0 flex-1 truncate rounded bg-ink-950 px-2 py-1.5 font-mono text-xs text-gold-300">{{ $gateway->callbackUrl() }}</code>
                                    <button type="button" data-copy="{{ $gateway->callbackUrl() }}" class="inline-flex shrink-0 items-center gap-1 rounded-lg bg-white/5 px-2.5 py-1.5 text-xs font-semibold text-iron-200 hover:bg-white/10">
                                        <x-icon name="copy" class="size-3.5" /> <span data-copy-label>Salin</span>
                                    </button>
                                </div>
                                @unless ($isConfigured)
                                    <p class="mt-2 text-xs text-iron-400">Isi di file .env server: <span class="font-mono text-iron-200">{{ implode(', ', $gateway->requiredEnvKeys()) }}</span></p>
                                @endunless
                            </div>
                        </div>
                    @endforeach
                    @error('payment_gateway') <p class="admin-error">{{ $message }}</p> @enderror
                </fieldset>
            </section>

            <section class="card space-y-5 p-5 sm:p-6">
                <div>
                    <h2 class="font-display text-xl text-white">Estimasi biaya transaksi</h2>
                    <p class="mt-1 text-sm text-iron-400">
                        Biaya asli tiap transaksi Tripay tercatat otomatis untuk analitik di Dashboard. Tarif ini hanya dipakai untuk pesanan yang biayanya
                        tidak tercatat (pesanan lama atau Midtrans). Samakan dengan tarif QRIS di dashboard Tripay.
                    </p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="payment_fee_flat" class="admin-label">Biaya tetap (Rp)</label>
                        <input id="payment_fee_flat" name="payment_fee_flat" type="number" min="0" max="100000" step="1" inputmode="numeric" class="admin-input"
                            value="{{ old('payment_fee_flat', Setting::get(Setting::PAYMENT_FEE_FLAT)) }}" @error('payment_fee_flat') aria-invalid="true" @enderror>
                        @error('payment_fee_flat') <p class="admin-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="payment_fee_percent" class="admin-label">Persentase dari harga (%)</label>
                        <input id="payment_fee_percent" name="payment_fee_percent" type="text" inputmode="decimal" maxlength="5" class="admin-input"
                            value="{{ old('payment_fee_percent', str_replace('.', ',', (string) Setting::get(Setting::PAYMENT_FEE_PERCENT))) }}" @error('payment_fee_percent') aria-invalid="true" @enderror>
                        @error('payment_fee_percent') <p class="admin-error">{{ $message }}</p> @enderror
                    </div>
                </div>
                <p class="admin-hint">Contoh tarif QRIS Tripay: Rp750 + 0,7%. Pesanan Rp50.000 → biaya Rp1.100.</p>
            </section>

            <button type="submit" class="btn-block bg-gold-400 px-6 text-sm text-ink-950"><x-icon name="check" /> Simpan</button>
        </form>
    @elseif ($tab === 'legal')
        {{-- ============ HALAMAN LEGAL ============ --}}
        <form method="POST" action="{{ route('admin.settings.update') }}" class="max-w-4xl space-y-6" novalidate>
            @csrf
            @method('PUT')
            <input type="hidden" name="tab" value="legal">

            <p class="text-sm text-iron-400">Ditautkan di footer semua halaman. Ditulis dengan Markdown seperti berita: <code>## Judul bagian</code>, <code>- poin</code>, <code>**tebal**</code>. Kosongkan untuk kembali ke teks bawaan. Tanggal "Terakhir diperbarui" otomatis berubah saat isinya diubah.</p>

            @foreach (\App\LegalPage::cases() as $legalPage)
                <section class="card space-y-3 p-5 sm:p-6">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="font-display text-xl text-white">{{ $legalPage->title() }}</h2>
                        <div class="flex items-center gap-3 text-xs">
                            <span class="text-iron-400">{{ $legalPage->isCustomized() ? 'Sudah diubah' : 'Teks bawaan' }} · {{ $legalPage->updatedAt()->locale('id')->translatedFormat('j F Y') }}</span>
                            <a href="{{ route('legal.show', $legalPage) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 font-semibold text-gold-300 hover:underline">Lihat <x-icon name="external" class="size-3.5" /></a>
                        </div>
                    </div>
                    <label for="{{ $legalPage->inputName() }}" class="sr-only">Isi {{ $legalPage->title() }}</label>
                    <textarea id="{{ $legalPage->inputName() }}" name="{{ $legalPage->inputName() }}" rows="16" maxlength="{{ \App\Http\Requests\Admin\SettingRequest::LEGAL_PAGE_MAX_LENGTH }}"
                        class="admin-input font-mono text-sm" @error($legalPage->inputName()) aria-invalid="true" @enderror>{{ old($legalPage->inputName(), $legalPage->body()) }}</textarea>
                    @error($legalPage->inputName()) <p class="admin-error">{{ $message }}</p> @enderror
                </section>
            @endforeach

            <div class="flex justify-end">
                <button type="submit" class="btn-block bg-gold-400 px-6 text-sm text-ink-950"><x-icon name="check" /> Simpan</button>
            </div>
        </form>
    @elseif ($tab === 'maintenance')
        {{-- ============ MAINTENANCE ============ --}}
        <form method="POST" action="{{ route('admin.settings.update') }}" class="max-w-3xl space-y-6" novalidate>
            @csrf
            @method('PUT')
            <input type="hidden" name="tab" value="maintenance">

            <section class="card space-y-5 p-5 sm:p-6">
                <div>
                    <h2 class="font-display text-xl text-white">Maintenance keseluruhan</h2>
                    <p class="mt-1 text-sm text-iron-400">Semua halaman publik (termasuk halaman pilih server) diganti halaman maintenance. Panel admin, pengiriman item ke plugin, callback pembayaran, dan halaman pesanan pemain tetap jalan. Kamu (admin login) tetap melihat website dengan strip penanda.</p>
                </div>

                <label class="flex cursor-pointer items-center justify-between gap-4 rounded-lg bg-white/5 px-4 py-3">
                    <span class="block text-sm font-semibold text-white">Aktifkan maintenance keseluruhan</span>
                    <input type="hidden" name="maintenance_enabled" value="0">
                    <input type="checkbox" name="maintenance_enabled" value="1" class="peer sr-only" @checked(old('maintenance_enabled', Setting::get(Setting::MAINTENANCE_ENABLED)) === '1')>
                    <span class="relative h-6 w-11 shrink-0 rounded-full bg-ink-700 transition peer-checked:bg-gold-400 peer-focus-visible:ring-2 peer-focus-visible:ring-gold-300 after:absolute after:top-0.5 after:left-0.5 after:size-5 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-5"></span>
                </label>

                <div>
                    <label for="maintenance_message" class="admin-label">Pesan (opsional)</label>
                    <textarea id="maintenance_message" name="maintenance_message" rows="3" maxlength="300" class="admin-input"
                        placeholder="mis. Kami sedang update Season 4. Sampai jumpa sebentar lagi!" @error('maintenance_message') aria-invalid="true" @enderror>{{ old('maintenance_message', Setting::get(Setting::MAINTENANCE_MESSAGE)) }}</textarea>
                    @error('maintenance_message')
                        <p class="admin-error">{{ $message }}</p>
                    @else
                        <p class="admin-hint">Kosongkan untuk memakai pesan bawaan.</p>
                    @enderror
                </div>

                <div>
                    <label for="maintenance_until" class="admin-label">Perkiraan selesai (opsional)</label>
                    <input id="maintenance_until" name="maintenance_until" type="text" maxlength="60" class="admin-input sm:max-w-xs"
                        value="{{ old('maintenance_until', Setting::get(Setting::MAINTENANCE_UNTIL)) }}" placeholder="mis. 20:00 WIB" @error('maintenance_until') aria-invalid="true" @enderror>
                    @error('maintenance_until')
                        <p class="admin-error">{{ $message }}</p>
                    @else
                        <p class="admin-hint">Teks bebas, hanya ditampilkan. Maintenance tetap dimatikan manual.</p>
                    @enderror
                </div>
            </section>

            <section class="card p-5 sm:p-6">
                <h2 class="font-display text-xl text-white">Maintenance per server</h2>
                <p class="mt-1 text-sm text-iron-400">Diatur di kartu masing-masing server pada tab <a href="{{ route('admin.settings', ['tab' => 'server']) }}" class="font-semibold text-gold-300 hover:underline">Server</a>.</p>
                <ul class="mt-4 divide-y divide-white/8">
                    @foreach ($servers as $server)
                        <li class="flex items-center justify-between gap-4 py-2.5 text-sm">
                            <span class="font-semibold text-white">{{ $server->name }}</span>
                            @if ($server->is_maintenance)
                                <span class="rounded-full bg-gold-400/15 px-2.5 py-1 text-xs font-bold text-gold-200">Maintenance</span>
                            @else
                                <span class="text-xs text-iron-400">Normal</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>

            <button type="submit" class="btn-block bg-gold-400 px-6 text-sm text-ink-950"><x-icon name="check" /> Simpan</button>
        </form>
    @else
        {{-- ============ WHATSAPP & KOMENTAR ============ --}}
        <form method="POST" action="{{ route('admin.settings.update') }}" class="max-w-3xl space-y-6" novalidate>
            @csrf
            @method('PUT')
            <input type="hidden" name="tab" value="lainnya">

            <section class="card space-y-5 p-5 sm:p-6">
                <div>
                    <h2 class="font-display text-xl text-white">WhatsApp admin</h2>
                    <p class="mt-1 text-sm text-iron-400">Tujuan pemain mengirim kode pesanan produk custom. Satu nomor untuk semua server.</p>
                </div>

                <div>
                    <label for="whatsapp_admin_number" class="admin-label">Nomor WhatsApp</label>
                    <input id="whatsapp_admin_number" name="whatsapp_admin_number" type="tel" inputmode="tel"
                        value="{{ old('whatsapp_admin_number', $whatsappAdminNumber ? '+'.$whatsappAdminNumber : '') }}"
                        class="admin-input font-mono sm:max-w-xs" placeholder="0812 3456 7890" @error('whatsapp_admin_number') aria-invalid="true" @enderror>
                    @error('whatsapp_admin_number')
                        <p class="admin-error">{{ $message }}</p>
                    @else
                        <p class="admin-hint">Boleh ditulis 0812…, 62812…, atau +62 812…. Kosongkan untuk menyembunyikan tombol WhatsApp.</p>
                    @enderror
                </div>

                @if ($whatsappAdminNumber)
                    <a href="https://wa.me/{{ $whatsappAdminNumber }}" target="_blank" rel="noopener"
                        class="inline-flex items-center gap-2 text-sm font-semibold text-emerald-400 hover:text-emerald-300">
                        <x-icon name="external" /> Tes buka chat wa.me/{{ $whatsappAdminNumber }}
                    </a>
                @else
                    <p class="flex items-start gap-2 rounded-lg bg-gold-500/10 px-3 py-2 text-xs text-gold-200">
                        <x-icon name="alert" class="mt-0.5 shrink-0" />
                        Nomor belum diatur — pemain yang membeli produk custom belum bisa mengirim kode lewat WhatsApp.
                    </p>
                @endif
            </section>

            <section class="card space-y-5 p-5 sm:p-6">
                <div>
                    <h2 class="font-display text-xl text-white">Komentar berita</h2>
                    <p class="mt-1 text-sm text-iron-400">Pemain berkomentar hanya dengan nickname, jadi nickname staff perlu dilindungi.</p>
                </div>

                <div>
                    <label for="staff_nicknames" class="admin-label">Nickname staff</label>
                    <textarea id="staff_nicknames" name="staff_nicknames" rows="3" maxlength="1000" class="admin-input font-mono"
                        placeholder="EvertaleAdmin" @error('staff_nicknames') aria-invalid="true" @enderror>{{ old('staff_nicknames', implode("\n", $staffNicknames)) }}</textarea>
                    @error('staff_nicknames')
                        <p class="admin-error">{{ $message }}</p>
                    @else
                        <p class="admin-hint">Satu per baris. Pemain tidak bisa berkomentar memakai nickname ini, supaya tidak ada yang menyamar jadi admin. Nickname pertama jadi penulis default berita.</p>
                    @enderror
                    @if ($staffNicknames === [])
                        <p class="mt-2 flex items-start gap-2 rounded-lg bg-gold-500/10 px-3 py-2 text-xs text-gold-200">
                            <x-icon name="alert" class="mt-0.5 shrink-0" /> Belum diisi — siapa pun bisa berkomentar memakai nama admin.
                        </p>
                    @endif
                </div>

                <div>
                    <label for="banned_words" class="admin-label">Kata terlarang</label>
                    <textarea id="banned_words" name="banned_words" rows="5" maxlength="5000" class="admin-input font-mono"
                        placeholder="satu kata per baris" @error('banned_words') aria-invalid="true" @enderror>{{ old('banned_words', implode("\n", $bannedWords)) }}</textarea>
                    @error('banned_words')
                        <p class="admin-error">{{ $message }}</p>
                    @else
                        <p class="admin-hint">Komentar yang mengandung kata ini (atau link) tidak langsung tampil, tapi masuk tab <span class="text-iron-300">Perlu ditinjau</span> di menu Komentar.</p>
                    @enderror
                </div>
            </section>

            <button type="submit" class="btn-block bg-gold-400 px-6 text-sm text-ink-950"><x-icon name="check" /> Simpan pengaturan</button>
        </form>
    @endif
</x-layouts.admin>
