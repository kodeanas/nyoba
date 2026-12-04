<?php

namespace App\Models;

use App\CoinTransactionType;
use App\DeliveryStatus;
use App\FulfillmentMode;
use App\OrderStatus;
use App\ProductOption;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Pesanan store, dibayar dengan Coin. Produk custom diproses admin: pemain mengirim kode ke WhatsApp admin.
 */
#[Fillable([
    'code', 'server_id', 'player_id', 'product_id', 'product_name', 'category_name', 'option_label', 'price_coins',
    'fulfillment_mode', 'custom_inputs', 'status', 'admin_note', 'processed_at',
])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    /** Huruf/angka kode pesanan — tanpa 0/O/1/I/L supaya tidak salah ketik saat dikirim lewat WhatsApp. */
    private const CODE_ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    private const CODE_PREFIX = 'EVT-';

    private const CODE_LENGTH = 6;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_coins' => 'integer',
            'fulfillment_mode' => FulfillmentMode::class,
            'custom_inputs' => 'array',
            'status' => OrderStatus::class,
            'processed_at' => 'datetime',
        ];
    }

    /**
     * Beli produk: potong saldo Coin dan catat pesanan dalam satu transaksi (saldo dikunci supaya tidak bisa minus).
     *
     * @param  list<array{label: string, type: string, value: string}>  $customInputs
     *
     * @throws ValidationException saldo tidak cukup
     */
    public static function place(Player $player, Product $product, array $customInputs = [], ?ProductOption $option = null): self
    {
        $option ??= $product->purchaseOptions()[0];

        return DB::transaction(function () use ($player, $product, $customInputs, $option): self {
            $wallet = Player::lockWallet($player->id);
            $price = $option->finalPriceCoins();
            $productName = $option->isDurationOption ? "{$product->name} ({$option->label()})" : $product->name;

            if ($wallet->coin_balance < $price) {
                throw ValidationException::withMessages(['coins' => 'Saldo Coin kamu tidak cukup untuk membeli produk ini.']);
            }

            $order = self::query()->create([
                'code' => self::generateUniqueCode(),
                'server_id' => $product->category->server_id,
                'player_id' => $player->id,
                'product_id' => $product->id,
                'product_name' => $productName,
                'category_name' => $product->category->name,
                'option_label' => $option->isDurationOption ? $option->label() : null,
                'price_coins' => $price,
                'fulfillment_mode' => $product->fulfillment_mode,
                'custom_inputs' => $customInputs === [] ? null : $customInputs,
                'status' => OrderStatus::Pending,
            ]);

            $wallet->applyCoinChange(-$price, CoinTransactionType::Purchase, "Beli {$productName} ({$order->code})", $order);
            $player->setAttribute('coin_balance', $wallet->coin_balance);

            OrderDelivery::createFor($order, $wallet, $product, $option);

            return $order;
        });
    }

    /**
     * Admin selesai memproses — kode pesanan dianggap terpakai.
     */
    public function complete(?string $note = null): void
    {
        $this->ensurePending();

        DB::transaction(function () use ($note): void {
            $this->update(['status' => OrderStatus::Completed, 'admin_note' => $note, 'processed_at' => now()]);
            $this->delivery()->open()->update(['status' => DeliveryStatus::Cancelled]);
        });
    }

    /**
     * Admin menolak pesanan: Coin dikembalikan penuh ke dompet pemain.
     */
    public function reject(string $reason): void
    {
        DB::transaction(function () use ($reason): void {
            $order = self::query()->whereKey($this->id)->lockForUpdate()->firstOrFail();
            $order->ensurePending();

            Player::lockWallet($order->player_id)
                ->applyCoinChange($order->price_coins, CoinTransactionType::OrderRefund, "Refund pesanan {$order->code} (ditolak)", $order);
            $order->update(['status' => OrderStatus::Rejected, 'admin_note' => $reason, 'processed_at' => now()]);
            $order->delivery()->open()->update(['status' => DeliveryStatus::Cancelled]);

            $this->setRawAttributes($order->getAttributes(), true);
        });
    }

    public function isPending(): bool
    {
        return $this->status === OrderStatus::Pending;
    }

    /**
     * Link WhatsApp ke admin berisi kode & detail pesanan. Null bila nomor admin belum diatur.
     */
    public function whatsappUrl(): ?string
    {
        $number = Setting::get(Setting::WHATSAPP_ADMIN_NUMBER);

        if (blank($number)) {
            return null;
        }

        $lines = [
            'Halo Admin Evertale, saya mau proses pesanan custom.',
            '',
            "Kode: {$this->code}",
            "Nickname: {$this->player->name} ({$this->player->editionLabel()})",
            "Produk: {$this->product_name} · {$this->category_name}",
        ];

        foreach ($this->custom_inputs ?? [] as $input) {
            $lines[] = "{$input['label']}: {$input['value']}";
        }

        return 'https://wa.me/'.$number.'?text='.rawurlencode(implode("\n", $lines));
    }

    /**
     * @return BelongsTo<Player, $this>
     */
    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }

    /**
     * Pengiriman otomatis ke server (hanya produk otomatis).
     *
     * @return HasOne<OrderDelivery, $this>
     */
    public function delivery(): HasOne
    {
        return $this->hasOne(OrderDelivery::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<Server, $this>
     */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeLatestFirst(Builder $query): void
    {
        $query->orderByDesc('created_at')->orderByDesc('id');
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    private function ensurePending(): void
    {
        if (! $this->isPending()) {
            throw new LogicException("Pesanan {$this->code} sudah diproses.");
        }
    }

    private static function generateUniqueCode(): string
    {
        do {
            $code = self::CODE_PREFIX;
            for ($i = 0; $i < self::CODE_LENGTH; $i++) {
                $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
        } while (self::query()->where('code', $code)->exists());

        return $code;
    }
}
