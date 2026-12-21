<?php

namespace App\Models;

use App\DeliveryStatus;
use App\Exceptions\PaymentGatewayException;
use App\FulfillmentMode;
use App\OrderStatus;
use App\PaymentGateway;
use App\PurchaseQuote;
use App\Rupiah;
use App\Services\MidtransSnap;
use App\Services\RankUpgrade;
use App\Services\Tripay;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Pesanan store, dibayar langsung dengan QRIS (Midtrans atau Tripay, dipilih di Global Setting) dalam Rupiah.
 * Pesanan baru dikirim/diproses setelah status lunas diverifikasi ke API penyedia, tidak pernah dari browser.
 * Produk custom diproses admin: pemain mengirim kode ke WhatsApp admin.
 */
#[Fillable([
    'code', 'server_id', 'player_id', 'product_id', 'product_name', 'category_name', 'option_label', 'grants_permanent_rank', 'rank_product_id', 'upgrade_from_product_id', 'upgrade_from_name', 'upgrade_credit', 'credit_label', 'price', 'gateway_fee',
    'fulfillment_mode', 'custom_inputs', 'delivery_commands', 'delivery_requires_online', 'status', 'admin_note', 'processed_at',
    'gateway', 'gateway_mode', 'snap_token', 'snap_redirect_url', 'checkout_url', 'qr_url', 'qr_string',
    'gateway_transaction_id', 'gateway_status', 'payment_type', 'expires_at', 'paid_at',
])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    /** Batas waktu bayar QR sejak checkout. */
    public const PAYMENT_WINDOW_MINUTES = 60;

    /** Nominal QRIS terkecil yang ditagihkan. Harga setelah potongan di bawah ini dinaikkan ke nilai ini. */
    public const MINIMUM_PAYMENT = 1_000;

    /** Batas nominal QRIS per transaksi. */
    public const MAXIMUM_PAYMENT = 10_000_000;

    /** transaction_status Midtrans yang berarti pembayaran gagal / tidak jadi. */
    private const MIDTRANS_FAILED_STATUSES = ['deny', 'cancel', 'expire', 'failure'];

    /** transaction_status Midtrans setelah lunas yang membatalkan pembayaran. */
    private const MIDTRANS_REVERSAL_STATUSES = ['refund', 'partial_refund', 'chargeback', 'partial_chargeback'];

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
            'price' => 'integer',
            'gateway_fee' => 'integer',
            'grants_permanent_rank' => 'boolean',
            'upgrade_credit' => 'integer',
            'fulfillment_mode' => FulfillmentMode::class,
            'custom_inputs' => 'array',
            'delivery_commands' => 'array',
            'delivery_requires_online' => 'boolean',
            'status' => OrderStatus::class,
            'gateway' => PaymentGateway::class,
            'processed_at' => 'datetime',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * Checkout: catat pesanan "Menunggu pembayaran" dengan harga & command yang dikunci saat ini.
     * Transaksi QRIS di penyedia dibuat setelahnya oleh controller. Harga 0 (mis. upgrade gratis) langsung dianggap lunas.
     *
     * Rank berfitur upgrade dan paket: harga dihitung ulang setelah baris pemain dikunci, supaya dua checkout bersamaan
     * tidak sama-sama lolos batas pembelian.
     *
     * @param  list<array{label: string, type: string, value: string}>  $customInputs
     * @param  PurchaseQuote|null  $quote  harga yang dilihat pemain; null = pilihan pertama dengan harga penuh
     *
     * @throws ValidationException rank sudah dimiliki, harga berubah, di luar jadwal jual, atau batas beli tercapai
     */
    public static function place(Player $player, Product $product, array $customInputs = [], ?PurchaseQuote $quote = null, PaymentGateway $gateway = PaymentGateway::Midtrans): self
    {
        $quote ??= PurchaseQuote::fullPrice($product->purchaseOptions()[0]);

        return DB::transaction(function () use ($player, $product, $customInputs, $quote, $gateway): self {
            $lockedPlayer = Player::query()->whereKey($player->id)->lockForUpdate()->firstOrFail();
            $quote = self::confirmRankQuote($lockedPlayer, $product, $quote);
            $option = $quote->option;
            $price = self::payableAmount($quote->price);

            self::ensurePurchasable($lockedPlayer, $product);

            $order = self::query()->create([
                'code' => self::generateUniqueCode(),
                'server_id' => $product->category->server_id,
                'player_id' => $player->id,
                'product_id' => $product->id,
                'product_name' => $option->orderLabel() !== null ? "{$product->name} ({$option->orderLabel()})" : $product->name,
                'category_name' => $product->category->name,
                'option_label' => $option->orderLabel(),
                'grants_permanent_rank' => $quote->grantsPermanentRank(),
                'rank_product_id' => $quote->grantedRank?->id,
                'upgrade_from_product_id' => $quote->upgradeFrom?->id,
                'upgrade_from_name' => $quote->upgradeFrom?->name,
                'upgrade_credit' => $quote->hasCredit() ? $quote->credit : null,
                'credit_label' => $quote->hasCredit() ? $quote->creditLabel() : null,
                'price' => $price,
                'fulfillment_mode' => $product->fulfillment_mode,
                'custom_inputs' => $customInputs === [] ? null : $customInputs,
                'delivery_commands' => $product->fulfillment_mode === FulfillmentMode::Automatic ? $quote->deliveryCommands() : null,
                'delivery_requires_online' => OrderDelivery::productRequiresOnline($product),
                'status' => OrderStatus::AwaitingPayment,
                'gateway' => $price > 0 ? $gateway : null,
                'gateway_mode' => $price > 0 ? $gateway->mode() : null,
                'expires_at' => now()->addMinutes(self::PAYMENT_WINDOW_MINUTES),
            ])->setRelation('player', $player);

            if ($price === 0) {
                $order->markPaid();
                $order->save();
            }

            return $order;
        });
    }

    /**
     * Nominal yang ditagihkan: 0 tetap gratis, selain itu minimal MINIMUM_PAYMENT.
     */
    public static function payableAmount(int $price): int
    {
        return $price <= 0 ? 0 : max($price, self::MINIMUM_PAYMENT);
    }

    /**
     * Jadwal jual dan batas beli per pemain. Dicek setelah baris pemain dikunci, jadi dua klik bersamaan tidak lolos dua-duanya.
     *
     * @throws ValidationException di luar jadwal atau batas sudah tercapai
     */
    private static function ensurePurchasable(Player $player, Product $product): void
    {
        if (! $product->isOnSale()) {
            throw ValidationException::withMessages(['option' => 'Produk ini sedang tidak dijual.']);
        }

        if ($product->purchase_limit !== null && self::countPurchasesTowardsLimit($player, $product) >= $product->purchase_limit) {
            throw ValidationException::withMessages(['option' => 'Kamu sudah mencapai batas pembelian produk ini.']);
        }
    }

    /**
     * Pembelian yang dihitung untuk batas: pesanan yang dibayar atau masih menunggu dibayar (tidak ditolak/dibatalkan),
     * selama jadwal jual produk (tanpa jadwal = sejak awal).
     */
    public static function countPurchasesTowardsLimit(Player $player, Product $product): int
    {
        return self::query()
            ->where('player_id', $player->id)
            ->where('product_id', $product->id)
            ->whereNotIn('status', [OrderStatus::Rejected, OrderStatus::Cancelled])
            ->when($product->available_from !== null, fn (Builder $query) => $query->where('created_at', '>=', $product->available_from))
            ->count();
    }

    /**
     * Hitung ulang harga rank / paket dengan data terbaru (pesanan sebelumnya mungkin baru saja masuk).
     *
     * @throws ValidationException rank sudah dimiliki atau harganya berubah
     */
    private static function confirmRankQuote(Player $player, Product $product, PurchaseQuote $quote): PurchaseQuote
    {
        if (! $product->isBundle() && ! $product->category->usesRankUpgrade()) {
            return $quote;
        }

        /** Pilihan asli produk: pilihan di quote paket sudah tanpa command (dipindah ke belakang isi paket). */
        $option = $product->findPurchaseOption($quote->option->key) ?? $quote->option;
        $freshQuote = app(RankUpgrade::class)->quoteFor($product, $option, $player);

        if ($freshQuote->isOwned) {
            throw ValidationException::withMessages(['option' => $product->isBundle()
                ? 'Kamu sudah punya rank di paket ini atau yang lebih tinggi.'
                : 'Kamu sudah punya rank ini atau yang lebih tinggi.']);
        }

        if ($freshQuote->price !== $quote->price) {
            throw ValidationException::withMessages(['price' => 'Harga berubah karena rank-mu baru diperbarui. Cek lagi sebelum membayar.']);
        }

        return $freshQuote;
    }

    /**
     * Ambil status terbaru dari penyedia tempat pesanan ini dibayar lalu terapkan. Bila transaksi tidak pernah
     * dibuat di penyedia dan batas waktunya lewat, pesanan dibatalkan.
     *
     * @throws PaymentGatewayException
     */
    public function syncWithGateway(): void
    {
        $applied = match ($this->gateway) {
            PaymentGateway::Tripay => $this->syncWithTripay(app(Tripay::class)),
            PaymentGateway::Midtrans => $this->syncWithMidtrans(app(MidtransSnap::class)),
            default => false,
        };

        if (! $applied && $this->isAwaitingPayment() && $this->isPastPaymentWindow()) {
            $this->transitionLocked(function (self $order): void {
                if ($order->isAwaitingPayment()) {
                    $order->status = OrderStatus::Cancelled;
                }
            });
        }
    }

    /**
     * Terapkan status dari Status API Midtrans. Idempoten: aman dipanggil berkali-kali / urutan notifikasi terbalik.
     *
     * @param  array<string, mixed>  $gateway  respons Status API Midtrans
     */
    public function applyMidtransStatus(array $gateway): void
    {
        $this->transitionLocked(function (self $order) use ($gateway): void {
            if (($gateway['order_id'] ?? null) !== $order->code) {
                Log::warning('Midtrans: order_id tidak cocok.', ['order' => $order->code, 'gateway_order_id' => $gateway['order_id'] ?? null]);

                return;
            }

            $transactionStatus = strtolower((string) ($gateway['transaction_status'] ?? ''));
            $fraudStatus = strtolower((string) ($gateway['fraud_status'] ?? 'accept'));

            $order->gateway_status = $transactionStatus;
            $order->gateway_transaction_id = $gateway['transaction_id'] ?? $order->gateway_transaction_id;
            $order->payment_type = $gateway['payment_type'] ?? $order->payment_type;

            $isPaid = $transactionStatus === 'settlement' || ($transactionStatus === 'capture' && $fraudStatus === 'accept');

            if ($isPaid && (int) round((float) ($gateway['gross_amount'] ?? 0)) !== $order->price) {
                $order->flagAmountMismatch($gateway['gross_amount'] ?? null);

                return;
            }

            match (true) {
                $isPaid => $order->markPaid(),
                in_array($transactionStatus, self::MIDTRANS_FAILED_STATUSES, true) && $order->status->isPaid() => $order->markReversed(),
                in_array($transactionStatus, self::MIDTRANS_FAILED_STATUSES, true) => $order->markUnpaid(),
                in_array($transactionStatus, self::MIDTRANS_REVERSAL_STATUSES, true) && $order->status->isPaid() => $order->markReversed(),
                default => null,
            };
        });
    }

    /**
     * Terapkan detail transaksi dari API Tripay. Idempoten seperti applyMidtransStatus().
     *
     * @param  array<string, mixed>  $gateway  data dari endpoint transaction/detail Tripay
     */
    public function applyTripayStatus(array $gateway): void
    {
        $this->transitionLocked(function (self $order) use ($gateway): void {
            if (($gateway['merchant_ref'] ?? null) !== $order->code) {
                Log::warning('Tripay: merchant_ref tidak cocok.', ['order' => $order->code, 'gateway_merchant_ref' => $gateway['merchant_ref'] ?? null]);

                return;
            }

            $status = strtoupper((string) ($gateway['status'] ?? ''));

            $order->gateway_status = strtolower($status);
            $order->gateway_transaction_id = $gateway['reference'] ?? $order->gateway_transaction_id;
            $order->payment_type = isset($gateway['payment_method']) ? strtolower((string) $gateway['payment_method']) : $order->payment_type;
            $order->gateway_fee = isset($gateway['fee_merchant']) ? (int) $gateway['fee_merchant'] : $order->gateway_fee;

            /** amount = yang dibayar pemain (harga + biaya yang dibebankan ke pemain, bila ada). */
            $paidForOrder = (int) ($gateway['amount'] ?? 0) - (int) ($gateway['fee_customer'] ?? 0);

            if ($status === 'PAID' && $paidForOrder !== $order->price) {
                $order->flagAmountMismatch($gateway['amount'] ?? null);

                return;
            }

            match (true) {
                $status === 'PAID' => $order->markPaid(),
                $status === 'REFUND' && $order->status->isPaid() => $order->markReversed(),
                in_array($status, ['EXPIRED', 'FAILED'], true) => $order->markUnpaid(),
                default => null,
            };
        });
    }

    public function isAwaitingPayment(): bool
    {
        return $this->status === OrderStatus::AwaitingPayment;
    }

    public function isPastPaymentWindow(): bool
    {
        return $this->expires_at === null || $this->expires_at->isPast();
    }

    /**
     * QR masih bisa dibayar: belum lewat batas waktu, transaksinya sudah dibuat di penyedia,
     * dan dibuat dengan mode kunci (Sandbox/Production) yang sedang dipakai.
     */
    public function canBePaid(): bool
    {
        if (! $this->isAwaitingPayment() || $this->isPastPaymentWindow()) {
            return false;
        }

        return match ($this->gateway) {
            PaymentGateway::Tripay => filled($this->gateway_transaction_id) && (filled($this->qr_url) || filled($this->checkout_url))
                && $this->gateway_mode === PaymentGateway::Tripay->mode(),
            PaymentGateway::Midtrans => filled($this->snap_token) && app(MidtransSnap::class)->issuedRedirectUrl($this->snap_redirect_url),
            default => false,
        };
    }

    public function formattedPrice(): string
    {
        return Rupiah::format($this->price);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function upgradeFrom(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'upgrade_from_product_id');
    }

    /**
     * Pesanan sudah dibayar dan selesai diproses (dikirim otomatis atau oleh admin).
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
     * Admin menolak pesanan yang sudah dibayar. Uang QRIS tidak bisa dikembalikan otomatis: admin mentransfer manual.
     */
    public function reject(string $reason): void
    {
        DB::transaction(function () use ($reason): void {
            $order = self::query()->whereKey($this->id)->lockForUpdate()->firstOrFail();
            $order->ensurePending();

            $order->update(['status' => OrderStatus::Rejected, 'admin_note' => $reason, 'processed_at' => now()]);
            $order->delivery()->open()->update(['status' => DeliveryStatus::Cancelled]);

            $this->setRawAttributes($order->getAttributes(), true);
        });
    }

    /**
     * Sudah dibayar, sedang dikirim / menunggu diproses admin.
     */
    public function isPending(): bool
    {
        return $this->status === OrderStatus::Pending;
    }

    /**
     * Masih menunggu dibayar tapi batas waktunya sudah lewat — dicek ulang ke penyedia oleh scheduler.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAwaitingExpiryCheck(Builder $query): void
    {
        $query->where('status', OrderStatus::AwaitingPayment)->where('expires_at', '<', now());
    }

    /**
     * Pesanan yang uangnya sudah diterima (untuk menghitung pemasukan).
     *
     * @param  Builder<self>  $query
     */
    public function scopePaid(Builder $query): void
    {
        $query->whereNotNull('paid_at')->where('price', '>', 0);
    }

    /**
     * @return bool true bila status dari Midtrans diterapkan; false bila transaksinya belum ada di Midtrans.
     *
     * @throws PaymentGatewayException
     */
    private function syncWithMidtrans(MidtransSnap $midtrans): bool
    {
        $status = $midtrans->fetchStatus($this->code);

        if ($status === null) {
            return false;
        }

        $this->applyMidtransStatus($status);

        return true;
    }

    /**
     * @return bool true bila status dari Tripay diterapkan; false bila transaksinya belum pernah dibuat di Tripay.
     *
     * @throws PaymentGatewayException
     */
    private function syncWithTripay(Tripay $tripay): bool
    {
        if (blank($this->gateway_transaction_id)) {
            return false;
        }

        $this->applyTripayStatus($tripay->fetchDetail($this->gateway_transaction_id));

        return true;
    }

    /**
     * Ubah status di dalam transaksi database dengan row lock, lalu salin hasilnya ke instance ini.
     *
     * @param  callable(self): void  $callback
     */
    private function transitionLocked(callable $callback): void
    {
        DB::transaction(function () use ($callback): void {
            $order = self::query()->whereKey($this->id)->lockForUpdate()->firstOrFail();

            $callback($order);

            $order->save();
            $this->setRawAttributes($order->getAttributes(), true);
        });
    }

    /**
     * Lunas: pesanan masuk antrean proses dan pengiriman otomatis dibuat sekali saja.
     * Pembayaran yang datang setelah pesanan dibatalkan (telat bayar) tetap diproses.
     */
    private function markPaid(): void
    {
        if (! in_array($this->status, [OrderStatus::AwaitingPayment, OrderStatus::Cancelled], true)) {
            return;
        }

        $this->status = OrderStatus::Pending;
        $this->paid_at = now();
        $this->save();

        OrderDelivery::createFor($this);
    }

    private function markUnpaid(): void
    {
        if ($this->isAwaitingPayment()) {
            $this->status = OrderStatus::Cancelled;
        }
    }

    /**
     * Pembayaran dibatalkan penyedia setelah lunas (refund/chargeback): pengiriman yang belum jalan dibatalkan.
     */
    private function markReversed(): void
    {
        if ($this->status === OrderStatus::Rejected) {
            return;
        }

        $wasDelivered = $this->delivery()->where('status', DeliveryStatus::Delivered)->exists() || $this->status === OrderStatus::Completed;

        $this->delivery()->open()->update(['status' => DeliveryStatus::Cancelled]);
        $this->status = OrderStatus::Rejected;
        $this->processed_at = now();
        $this->admin_note = "Pembayaran dibatalkan {$this->gateway?->label()} ({$this->gateway_status}).".($wasDelivered ? ' Item sudah terkirim, periksa manual.' : '');

        Log::warning("{$this->gateway?->label()}: pembayaran pesanan {$this->code} dibatalkan setelah lunas.", ['delivered' => $wasDelivered]);
    }

    private function flagAmountMismatch(mixed $gatewayAmount): void
    {
        Log::critical("{$this->gateway?->label()}: nominal dibayar tidak sama dengan harga pesanan. Pesanan tidak diproses.", [
            'order' => $this->code, 'price' => $this->price, 'gateway_amount' => $gatewayAmount,
        ]);

        $this->admin_note = "Nominal dari {$this->gateway?->label()} tidak cocok (".($gatewayAmount ?? '-').'). Periksa manual.';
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
     * Link WhatsApp admin untuk pemain yang bingung soal pesanannya (bayar, status, item belum masuk).
     * Null bila nomor admin dikosongkan.
     */
    public function supportWhatsappUrl(): ?string
    {
        $number = Setting::get(Setting::WHATSAPP_ADMIN_NUMBER);

        if (blank($number)) {
            return null;
        }

        $message = "Halo Admin Evertale, saya butuh bantuan soal pesanan {$this->code} ({$this->status->label()}).";

        return 'https://wa.me/'.$number.'?text='.rawurlencode($message);
    }

    /**
     * Nomor WhatsApp admin dalam format lokal untuk ditampilkan, mis. 6285855249767 → 085855249767.
     */
    public static function supportWhatsappNumber(): ?string
    {
        $number = Setting::get(Setting::WHATSAPP_ADMIN_NUMBER);

        if (blank($number)) {
            return null;
        }

        return str_starts_with($number, '62') ? '0'.substr($number, 2) : $number;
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
