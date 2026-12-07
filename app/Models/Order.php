<?php

namespace App\Models;

use App\CoinTransactionType;
use App\DeliveryStatus;
use App\FulfillmentMode;
use App\OrderStatus;
use App\PurchaseQuote;
use App\Services\RankUpgrade;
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
    'code', 'server_id', 'player_id', 'product_id', 'product_name', 'category_name', 'option_label', 'grants_permanent_rank', 'rank_product_id', 'upgrade_from_product_id', 'upgrade_from_name', 'upgrade_credit_coins', 'credit_label', 'price_coins',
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
            'grants_permanent_rank' => 'boolean',
            'upgrade_credit_coins' => 'integer',
            'fulfillment_mode' => FulfillmentMode::class,
            'custom_inputs' => 'array',
            'status' => OrderStatus::class,
            'processed_at' => 'datetime',
        ];
    }

    /**
     * Beli produk: potong saldo Coin dan catat pesanan dalam satu transaksi (saldo dikunci supaya tidak bisa minus).
     *
     * Rank berfitur upgrade dan paket: harga dihitung ulang setelah saldo dikunci, supaya dua pembelian bersamaan
     * tidak sama-sama mendapat potongan dari rank yang sama.
     *
     * @param  list<array{label: string, type: string, value: string}>  $customInputs
     * @param  PurchaseQuote|null  $quote  harga yang dilihat pemain; null = pilihan pertama dengan harga penuh
     *
     * @throws ValidationException saldo tidak cukup, rank sudah dimiliki, atau harga berubah
     */
    public static function place(Player $player, Product $product, array $customInputs = [], ?PurchaseQuote $quote = null): self
    {
        $quote ??= PurchaseQuote::fullPrice($product->purchaseOptions()[0]);

        return DB::transaction(function () use ($player, $product, $customInputs, $quote): self {
            $wallet = Player::lockWallet($player->id);
            $quote = self::confirmRankQuote($wallet, $product, $quote);
            $option = $quote->option;
            $price = $quote->priceCoins;
            $productName = $option->isDurationOption ? "{$product->name} ({$option->label()})" : $product->name;
            $description = match (true) {
                $quote->isUpgrade() => "{$productName}, upgrade dari {$quote->upgradeFrom->name}",
                $quote->hasCredit() => "{$productName}, {$quote->creditLabel()}",
                default => $productName,
            };

            self::ensurePurchasable($wallet, $product);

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
                'grants_permanent_rank' => $quote->grantsPermanentRank(),
                'rank_product_id' => $quote->grantedRank?->id,
                'upgrade_from_product_id' => $quote->upgradeFrom?->id,
                'upgrade_from_name' => $quote->upgradeFrom?->name,
                'upgrade_credit_coins' => $quote->hasCredit() ? $quote->creditCoins : null,
                'credit_label' => $quote->hasCredit() ? $quote->creditLabel() : null,
                'price_coins' => $price,
                'fulfillment_mode' => $product->fulfillment_mode,
                'custom_inputs' => $customInputs === [] ? null : $customInputs,
                'status' => OrderStatus::Pending,
            ]);

            $wallet->applyCoinChange(-$price, CoinTransactionType::Purchase, "Beli {$description} ({$order->code})", $order);
            $player->setAttribute('coin_balance', $wallet->coin_balance);

            OrderDelivery::createFor($order, $wallet, $product, $quote->deliveryCommands());

            return $order;
        });
    }

    /**
     * Jadwal jual dan batas beli per pemain. Dicek setelah saldo dikunci, jadi dua klik bersamaan tidak lolos dua-duanya.
     *
     * @throws ValidationException di luar jadwal atau batas sudah tercapai
     */
    private static function ensurePurchasable(Player $wallet, Product $product): void
    {
        if (! $product->isOnSale()) {
            throw ValidationException::withMessages(['option' => 'Produk ini sedang tidak dijual.']);
        }

        if ($product->purchase_limit !== null && self::countPurchasesTowardsLimit($wallet, $product) >= $product->purchase_limit) {
            throw ValidationException::withMessages(['option' => 'Kamu sudah mencapai batas pembelian produk ini.']);
        }
    }

    /**
     * Pembelian yang dihitung untuk batas: pesanan yang tidak ditolak, selama jadwal jual produk (tanpa jadwal = sejak awal).
     */
    public static function countPurchasesTowardsLimit(Player $player, Product $product): int
    {
        return self::query()
            ->where('player_id', $player->id)
            ->where('product_id', $product->id)
            ->where('status', '!=', OrderStatus::Rejected)
            ->when($product->available_from !== null, fn (Builder $query) => $query->where('created_at', '>=', $product->available_from))
            ->count();
    }

    /**
     * Hitung ulang harga rank / paket dengan data terbaru (pesanan sebelumnya mungkin baru saja masuk).
     *
     * @throws ValidationException rank sudah dimiliki atau harganya berubah
     */
    private static function confirmRankQuote(Player $wallet, Product $product, PurchaseQuote $quote): PurchaseQuote
    {
        if (! $product->isBundle() && ! $product->category->usesRankUpgrade()) {
            return $quote;
        }

        /** Pilihan asli produk: pilihan di quote paket sudah tanpa command (dipindah ke belakang isi paket). */
        $option = $product->findPurchaseOption($quote->option->key) ?? $quote->option;
        $freshQuote = app(RankUpgrade::class)->quoteFor($product, $option, $wallet);

        if ($freshQuote->isOwned) {
            throw ValidationException::withMessages(['option' => $product->isBundle()
                ? 'Kamu sudah punya rank di paket ini atau yang lebih tinggi.'
                : 'Kamu sudah punya rank ini atau yang lebih tinggi.']);
        }

        if ($freshQuote->priceCoins !== $quote->priceCoins) {
            throw ValidationException::withMessages(['price' => 'Harga berubah karena rank-mu baru diperbarui. Cek lagi sebelum membayar.']);
        }

        return $freshQuote;
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function upgradeFrom(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'upgrade_from_product_id');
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
