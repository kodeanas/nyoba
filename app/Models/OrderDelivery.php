<?php

namespace App\Models;

use App\BundleItem;
use App\DeliveryStatus;
use App\FulfillmentMode;
use Database\Factories\OrderDeliveryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Pengiriman otomatis satu pesanan ke server Minecraft. Plugin menarik yang menunggu (pull), menjalankan command
 * sebagai console, lalu melapor (ack). id publik dipakai plugin untuk mencegah eksekusi ganda.
 */
#[Fillable([
    'public_id', 'order_id', 'player_uuid', 'player_name', 'is_bedrock', 'commands', 'requires_online',
    'status', 'attempts', 'last_sent_at', 'delivered_at', 'output',
])]
class OrderDelivery extends Model
{
    /** @use HasFactory<OrderDeliveryFactory> */
    use HasFactory;

    /** Maksimal pengiriman per tarikan plugin. */
    public const PULL_LIMIT = 25;

    /** Pengiriman yang sudah diambil tapi belum dilaporkan selama ini dikirim ulang. */
    public const RESEND_AFTER_SECONDS = 120;

    /** Pengiriman "Menunggu" lebih lama dari ini padahal server online = perlu dicek admin. */
    public const STUCK_AFTER_MINUTES = 60;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_bedrock' => 'boolean',
            'commands' => 'array',
            'requires_online' => 'boolean',
            'status' => DeliveryStatus::class,
            'attempts' => 'integer',
            'last_sent_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    /**
     * Buat pengiriman untuk pesanan produk otomatis yang sudah dibayar, dari command yang dikunci saat checkout.
     * {player} di command diganti nama pemain, {uuid} dengan UUID-nya. Pesanan custom / tanpa command tidak dikirim.
     */
    public static function createFor(Order $order): ?self
    {
        $player = $order->player;
        $commands = array_values(array_filter(array_map('trim', $order->delivery_commands ?? []), fn (string $command): bool => $command !== ''));

        if ($order->fulfillment_mode !== FulfillmentMode::Automatic || $commands === [] || $order->delivery()->exists()) {
            return null;
        }

        return self::query()->create([
            'public_id' => 'dlv_'.Str::lower((string) Str::ulid()),
            'order_id' => $order->id,
            'player_uuid' => $player->minecraft_uuid,
            'player_name' => $player->name,
            'is_bedrock' => $player->edition === 'bedrock',
            'commands' => array_map(fn (string $command): string => ltrim(strtr($command, [
                '{player}' => $player->name,
                '{uuid}' => (string) $player->minecraft_uuid,
            ]), '/'), $commands),
            'requires_online' => $order->delivery_requires_online,
            'status' => DeliveryStatus::Waiting,
        ]);
    }

    /**
     * Produk (atau salah satu isi paketnya) harus dikirim saat pemain online.
     */
    public static function productRequiresOnline(Product $product): bool
    {
        return $product->requires_online || collect($product->bundleItems())->contains(fn (BundleItem $item): bool => (bool) $item->product->requires_online);
    }

    /**
     * Ambil pengiriman untuk plugin dan tandai "Sedang dikirim". Pemain yang sedang online didahulukan.
     *
     * @param  list<string>  $onlinePlayerNames
     * @return Collection<int, self>
     */
    public static function pullForPlugin(Server $server, array $onlinePlayerNames): Collection
    {
        return DB::transaction(function () use ($server, $onlinePlayerNames): Collection {
            $onlineNames = array_values(array_unique(array_map(fn (string $name): string => mb_strtolower($name), $onlinePlayerNames)));

            $deliveries = self::query()
                ->forServer($server)
                ->pullable()
                ->when($onlineNames !== [], fn (Builder $query) => $query->orderByRaw(
                    'case when lower(player_name) in ('.implode(',', array_fill(0, count($onlineNames), '?')).') then 0 else 1 end',
                    $onlineNames,
                ))
                ->orderBy('id')
                ->limit(self::PULL_LIMIT)
                ->lockForUpdate()
                ->get();

            foreach ($deliveries as $delivery) {
                $delivery->update([
                    'status' => DeliveryStatus::Sent,
                    'attempts' => $delivery->attempts + 1,
                    'last_sent_at' => now(),
                ]);
            }

            return $deliveries;
        });
    }

    /**
     * Terapkan laporan plugin. Idempoten: laporan untuk pengiriman yang sudah berhasil/dibatalkan diabaikan.
     */
    public function applyResult(bool $isSuccessful, ?string $output): void
    {
        DB::transaction(function () use ($isSuccessful, $output): void {
            $delivery = self::query()->whereKey($this->id)->lockForUpdate()->firstOrFail();

            if (in_array($delivery->status, [DeliveryStatus::Delivered, DeliveryStatus::Cancelled], true)) {
                if ($delivery->status === DeliveryStatus::Cancelled && $isSuccessful) {
                    Log::warning('Pengiriman yang sudah dibatalkan tetap dijalankan plugin. Cek pesanan ini.', ['delivery' => $delivery->public_id]);
                }

                return;
            }

            $output = $output === null ? null : Str::limit($output, 490);

            if (! $isSuccessful) {
                $delivery->update(['status' => DeliveryStatus::Failed, 'output' => $output]);

                return;
            }

            $delivery->update(['status' => DeliveryStatus::Delivered, 'delivered_at' => now(), 'output' => $output]);

            $order = $delivery->order;
            if ($order->isPending()) {
                $order->complete('Dikirim otomatis oleh server.');
            }
        });

        $this->refresh();
    }

    /**
     * Admin mengirim ulang pengiriman yang gagal.
     */
    public function retry(): void
    {
        $this->update(['status' => DeliveryStatus::Waiting, 'output' => null]);
    }

    /**
     * Sedang di tangan plugin (baru diambil, belum dilaporkan). Pesanan jangan diproses manual dulu supaya tidak dobel.
     */
    public function isInFlight(): bool
    {
        return $this->status === DeliveryStatus::Sent
            && $this->last_sent_at?->gt(now()->subSeconds(self::RESEND_AFTER_SECONDS));
    }

    /**
     * Data yang dikirim ke plugin.
     *
     * @return array{id: string, orderCode: string, player: array{uuid: ?string, name: string, bedrock: bool}, requiresOnline: bool, commands: list<string>, createdAt: int}
     */
    public function toPluginPayload(): array
    {
        return [
            'id' => $this->public_id,
            'orderCode' => $this->order->code,
            'player' => ['uuid' => $this->player_uuid, 'name' => $this->player_name, 'bedrock' => $this->is_bedrock],
            'requiresOnline' => $this->requires_online,
            'commands' => $this->commands,
            'createdAt' => $this->created_at->getTimestamp(),
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Pengiriman pesanan server ini.
     *
     * @param  Builder<self>  $query
     */
    public function scopeForServer(Builder $query, Server $server): void
    {
        $query->whereIn('order_id', Order::query()->select('id')->where('server_id', $server->id));
    }

    /**
     * Menunggu, atau sudah diambil tapi tidak dilaporkan dalam 2 menit.
     *
     * @param  Builder<self>  $query
     */
    public function scopePullable(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('status', DeliveryStatus::Waiting)
            ->orWhere(fn (Builder $query) => $query
                ->where('status', DeliveryStatus::Sent)
                ->where('last_sent_at', '<', now()->subSeconds(self::RESEND_AFTER_SECONDS))));
    }

    /**
     * Belum selesai (bisa dibatalkan saat admin memproses pesanan manual).
     *
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', [DeliveryStatus::Waiting, DeliveryStatus::Sent, DeliveryStatus::Failed]);
    }
}
