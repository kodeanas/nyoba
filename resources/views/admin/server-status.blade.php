{{--
    Status koneksi plugin EvertaleWebStatistic + performa server yang sedang dikelola (khusus admin).
    @var \App\Models\Server $server
    @var \App\Services\ServerStatus $serverStatus
    @var array{tps: ?float, mspt: ?float, uptimeSeconds: ?int}|null $performance
    @var array{total: ?float, receivedAt: \Illuminate\Support\Carbon, isStale: bool, lastResyncAt: ?\Illuminate\Support\Carbon, cacheEntries: ?int}|null $economy
    @var array{status: array{lastReceivedAt: ?int, stale: bool}, economy: array{lastReceivedAt: ?int, stale: bool}} $health
    @var bool $isSecretConfigured
    @var string $pluginEndpoint
--}}
@php
    use Illuminate\Support\Carbon;

    $formatUptime = function (?int $seconds): string {
        if ($seconds === null) {
            return '—';
        }
        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        return trim(($days ? $days.' hari ' : '').($hours ? $hours.' jam ' : '').$minutes.' menit');
    };

    $tps = $performance['tps'] ?? null;
    $tpsClass = match (true) {
        $tps === null => 'text-iron-400',
        $tps >= 19 => 'text-emerald-400',
        $tps >= 15 => 'text-gold-300',
        default => 'text-red-300',
    };

    $connections = [
        ['label' => 'Data status', 'interval' => 'tiap 60 detik', 'health' => $health['status']],
        ['label' => 'Data ekonomi', 'interval' => 'tiap 5 menit', 'health' => $health['economy']],
    ];

    /** Secret plugin server ini (lihat Server::webbridgeSecret). */
    $secretRows = [
        ['plugin' => 'statistic', 'label' => 'secret EvertaleWebStatistic', 'env' => 'WEBBRIDGE_SECRET', 'missing' => 'semua kiriman status, ekonomi, dan sinkron pemain dari server ini ditolak.'],
        ['plugin' => 'store', 'label' => 'secret EvertaleStore (pengiriman pesanan)', 'env' => 'WEBBRIDGE_STORE_SECRET', 'missing' => 'plugin pengiriman di server ini tidak bisa mengambil pesanan.'],
    ];
@endphp

<x-layouts.admin title="Status Server" active="server-status" description="Data {{ $server->name }} dari plugin EvertaleWebStatistic di server itu. TPS dan uptime hanya terlihat di sini.">
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card p-4">
            <p class="text-xs font-bold uppercase tracking-wider text-iron-500">Server</p>
            @if ($serverStatus->isOnline())
                <p class="mt-1 text-2xl font-bold text-emerald-400">Online</p>
                <p class="text-sm text-iron-400">{{ $serverStatus->onlineCount() }}{{ $serverStatus->maxPlayers() ? ' / '.$serverStatus->maxPlayers() : '' }} pemain</p>
            @else
                <p class="mt-1 text-2xl font-bold text-iron-300">Offline</p>
                <p class="text-sm text-iron-400">{{ $serverStatus->lastStatusAt() ? 'Terakhir '.$serverStatus->lastStatusAt()->diffForHumans() : 'Belum pernah kirim data' }}</p>
            @endif
        </div>
        <div class="card p-4">
            <p class="text-xs font-bold uppercase tracking-wider text-iron-500">TPS</p>
            <p class="mt-1 text-2xl font-bold {{ $tpsClass }}">{{ $tps !== null ? number_format($tps, 2) : '—' }}</p>
            <p class="text-sm text-iron-400">Ideal 20</p>
        </div>
        <div class="card p-4">
            <p class="text-xs font-bold uppercase tracking-wider text-iron-500">MSPT</p>
            <p class="mt-1 text-2xl font-bold text-white">{{ isset($performance['mspt']) ? number_format($performance['mspt'], 1).' ms' : '—' }}</p>
            <p class="text-sm text-iron-400">Di bawah 50 ms = aman</p>
        </div>
        <div class="card p-4">
            <p class="text-xs font-bold uppercase tracking-wider text-iron-500">Uptime</p>
            <p class="mt-1 text-2xl font-bold text-white">{{ $formatUptime($performance['uptimeSeconds'] ?? null) }}</p>
            <p class="text-sm text-iron-400">Restart harian 05:00</p>
        </div>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <section class="card p-5 sm:p-6" aria-labelledby="koneksi-plugin">
            <h2 id="koneksi-plugin" class="font-display text-xl text-white">Koneksi plugin</h2>
            <ul class="mt-4 divide-y divide-white/5">
                @foreach ($connections as $connection)
                    @php($receivedAt = $connection['health']['lastReceivedAt'] ? Carbon::createFromTimestamp($connection['health']['lastReceivedAt']) : null)
                    <li class="flex items-center justify-between gap-3 py-3">
                        <div>
                            <p class="font-semibold text-white">{{ $connection['label'] }}</p>
                            <p class="text-xs text-iron-400">Dikirim plugin {{ $connection['interval'] }}</p>
                        </div>
                        <div class="text-right">
                            @if ($receivedAt === null)
                                <span class="rounded-full bg-white/10 px-2.5 py-0.5 text-xs font-bold text-iron-300">Belum pernah</span>
                            @elseif ($connection['health']['stale'])
                                <span class="rounded-full bg-red-500/15 px-2.5 py-0.5 text-xs font-bold text-red-300">Terputus</span>
                            @else
                                <span class="rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-xs font-bold text-emerald-400">Lancar</span>
                            @endif
                            @if ($receivedAt)
                                <p class="mt-1 text-xs text-iron-400" title="{{ $receivedAt->format('d M Y H:i:s') }}">{{ $receivedAt->diffForHumans() }}</p>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>

            @if ($economy)
                <dl class="mt-2 space-y-1.5 border-t border-white/5 pt-4 text-sm">
                    <div class="flex justify-between gap-3">
                        <dt class="text-iron-400">Resync ekonomi terakhir</dt>
                        <dd class="text-iron-200">{{ $economy['lastResyncAt']?->format('d M Y H:i') ?? 'Belum pernah' }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-iron-400">Pemain tercatat di cache plugin</dt>
                        <dd class="text-iron-200">{{ $economy['cacheEntries'] ?? '—' }}</dd>
                    </div>
                </dl>
            @endif
        </section>

        <section class="card p-5 sm:p-6" aria-labelledby="sinkron-pemain">
            <h2 id="sinkron-pemain" class="font-display text-xl text-white">Cek nickname store</h2>
            <p class="mt-1 text-sm text-iron-400">Nickname di store {{ $server->name }} harus pernah join {{ $server->name }}. Data dikirim plugin saat server start dan dari setiap kiriman status.</p>
            <dl class="mt-4 space-y-2 text-sm">
                <div class="flex justify-between gap-3">
                    <dt class="text-iron-400">Status</dt>
                    <dd>
                        @if ($playerSync['isEnforcing'])
                            <span class="rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-xs font-bold text-emerald-400">Aktif</span>
                        @else
                            <span class="rounded-full bg-gold-500/15 px-2.5 py-0.5 text-xs font-bold text-gold-300">Menunggu sinkron pertama</span>
                        @endif
                    </dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-iron-400">Pemain tercatat</dt>
                    <dd class="text-iron-200">{{ number_format($playerSync['knownCount'], 0, ',', '.') }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-iron-400">Sinkron penuh terakhir</dt>
                    <dd class="text-iron-200">{{ $playerSync['lastFullSyncAt']?->format('d M Y H:i') ?? 'Belum pernah' }}</dd>
                </div>
            </dl>
            @unless ($playerSync['isEnforcing'])
                <p class="mt-4 text-xs text-iron-500">Sampai sinkron pertama diterima, semua nickname yang formatnya benar tetap bisa belanja.</p>
            @endunless

            <h3 class="mt-6 border-t border-white/5 pt-4 text-sm font-bold text-white">Data rank pemain</h3>
            <p class="mt-1 text-xs text-iron-400">Grup LuckPerms permanen pemain, dipakai untuk upgrade rank bayar selisih.</p>
            <dl class="mt-3 space-y-2 text-sm">
                <div class="flex justify-between gap-3">
                    <dt class="text-iron-400">Status</dt>
                    <dd>
                        @if ($rankSync['lastSyncAt'])
                            <span class="rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-xs font-bold text-emerald-400">Aktif</span>
                        @else
                            <span class="rounded-full bg-gold-500/15 px-2.5 py-0.5 text-xs font-bold text-gold-300">Menunggu laporan pertama</span>
                        @endif
                    </dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-iron-400">Pemain dengan rank permanen</dt>
                    <dd class="text-iron-200">{{ number_format($rankSync['playersWithGroups'], 0, ',', '.') }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-iron-400">Laporan rank penuh terakhir</dt>
                    <dd class="text-iron-200">{{ $rankSync['lastSyncAt']?->format('d M Y H:i') ?? 'Belum pernah' }}</dd>
                </div>
            </dl>
            @unless ($rankSync['lastSyncAt'])
                <p class="mt-4 text-xs text-iron-500">Sampai laporan pertama diterima, semua rank dijual harga penuh dan tidak ada yang ditutup.</p>
            @endunless
        </section>

        <section class="card p-5 sm:p-6" aria-labelledby="antrean-pengiriman">
            <h2 id="antrean-pengiriman" class="font-display text-xl text-white">Pengiriman otomatis</h2>
            <p class="mt-1 text-sm text-iron-400">Pesanan produk otomatis diambil plugin tiap ±20 detik. Saat server mati, pesanan menunggu di sini.</p>
            <dl class="mt-4 space-y-2 text-sm">
                <div class="flex justify-between gap-3">
                    <dt class="text-iron-400">Menunggu dikirim</dt>
                    <dd class="text-iron-200">{{ $deliveryQueue['waitingCount'] }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-iron-400">Gagal</dt>
                    <dd @class(['font-semibold text-red-300' => $deliveryQueue['failedCount'] > 0, 'text-iron-200' => $deliveryQueue['failedCount'] === 0])>{{ $deliveryQueue['failedCount'] }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-iron-400">Tarikan plugin terakhir</dt>
                    <dd class="text-iron-200" @if ($deliveryQueue['lastPullAt']) title="{{ $deliveryQueue['lastPullAt']->format('d M Y H:i:s') }}" @endif>{{ $deliveryQueue['lastPullAt']?->diffForHumans() ?? 'Belum pernah' }}</dd>
                </div>
            </dl>
            @if ($deliveryQueue['stuckCount'] > 0)
                <p class="mt-4 rounded-lg bg-red-500/10 px-3 py-2 text-sm text-red-300">
                    {{ $deliveryQueue['stuckCount'] }} pesanan menunggu lebih dari 1 jam padahal server online. Cek apakah fitur pengiriman di plugin sudah aktif.
                </p>
            @endif
            @if ($deliveryQueue['failedCount'] > 0)
                <a href="{{ route('admin.orders.index') }}" class="mt-4 inline-flex items-center gap-1.5 text-sm font-semibold text-gold-300 hover:text-gold-200">
                    Lihat pesanan <x-icon name="arrow-right" />
                </a>
            @endif
        </section>

        <section class="card p-5 sm:p-6" aria-labelledby="pengaturan-plugin">
            <h2 id="pengaturan-plugin" class="font-display text-xl text-white">Pengaturan plugin</h2>
            <p class="mt-1 text-sm text-iron-400">
                Untuk plugin di server <span class="font-semibold text-iron-200">{{ $server->name }}</span>. Isi di <code class="font-mono text-iron-200">config.yml</code> plugin, lalu jalankan reload
                (<code class="font-mono text-iron-200">/webbridge reload</code>). Endpoint-nya sama untuk semua server; website mengenali server dari secret-nya.
            </p>

            <p class="admin-label mt-5">endpoint</p>
            <div class="flex items-center gap-2">
                <code class="min-w-0 flex-1 truncate rounded bg-ink-950 px-3 py-2 font-mono text-sm text-gold-300">{{ $pluginEndpoint }}</code>
                <button type="button" data-copy="{{ $pluginEndpoint }}" class="inline-flex shrink-0 items-center gap-1 rounded-lg bg-white/5 px-2.5 py-2 text-xs font-semibold text-iron-200 hover:bg-white/10">
                    <x-icon name="copy" class="size-3.5" /> <span data-copy-label>Salin</span>
                </button>
            </div>

            @foreach ($secretRows as $secretRow)
                @php($secret = $server->webbridgeSecret($secretRow['plugin']))
                <p class="admin-label mt-5">{{ $secretRow['label'] }}</p>
                @if ($server->usesEnvWebbridgeSecret($secretRow['plugin']))
                    <p class="text-sm text-iron-200">Memakai <code class="font-mono">{{ $secretRow['env'] }}</code> dari environment. Isi plugin dengan nilai yang sama persis.</p>
                @elseif ($secret !== '')
                    <div class="flex items-center gap-2">
                        <code class="min-w-0 flex-1 truncate rounded bg-ink-950 px-3 py-2 font-mono text-sm text-iron-200 blur-sm transition hover:blur-none focus:blur-none" tabindex="0" title="Arahkan kursor untuk melihat">{{ $secret }}</code>
                        <button type="button" data-copy="{{ $secret }}" class="inline-flex shrink-0 items-center gap-1 rounded-lg bg-white/5 px-2.5 py-2 text-xs font-semibold text-iron-200 hover:bg-white/10">
                            <x-icon name="copy" class="size-3.5" /> <span data-copy-label>Salin</span>
                        </button>
                    </div>
                @else
                    <p class="rounded-lg bg-red-500/10 px-3 py-2 text-sm text-red-300">Belum dibuat, jadi {{ $secretRow['missing'] }}</p>
                @endif
                @continue($server->usesEnvWebbridgeSecret($secretRow['plugin']))
                <form method="POST" action="{{ route('admin.server-status.secret') }}" class="mt-2"
                    @if ($secret !== '') data-confirm-label="Buat baru" data-confirm-tone="danger" data-confirm="Secret lama {{ $server->name }} langsung tidak berlaku. Plugin harus diisi secret baru dulu supaya bisa terhubung lagi. Lanjutkan?" @endif>
                    @csrf
                    <input type="hidden" name="plugin" value="{{ $secretRow['plugin'] }}">
                    <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-white/5 px-3 py-2 text-xs font-semibold text-iron-200 hover:bg-white/10">
                        <x-icon name="shield" class="size-3.5" /> {{ $secret === '' ? 'Buat secret' : 'Buat secret baru' }}
                    </button>
                </form>
            @endforeach
        </section>
    </div>
</x-layouts.admin>
