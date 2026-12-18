<?php

namespace App\Models;

use App\CoinTransactionType;
use App\CustomCoinTopUp;
use App\Exceptions\PaymentGatewayException;
use App\PaymentGateway;
use App\Services\MidtransSnap;
use App\Services\Tripay;
use App\TopUpStatus;
use Database\Factories\CoinTopUpFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Top up Coin lewat QRIS Midtrans Snap atau Tripay. Coin HANYA ditambahkan dari status yang sudah diverifikasi
 * ke API penyedia (notifikasi webhook / cek status), tidak pernah dari callback browser.
 */
#[Fillable([
    'code', 'player_id', 'coin_package_id', 'package_name', 'coin_amount', 'price', 'status', 'gateway', 'gateway_mode',
    'snap_token', 'snap_redirect_url', 'checkout_url', 'qr_url', 'qr_string', 'gateway_transaction_id', 'gateway_status', 'payment_type',
    'note', 'expires_at', 'paid_at', 'reversed_at',
])]
class CoinTopUp extends Model
{
    /** @use HasFactory<CoinTopUpFactory> */
    use HasFactory;

    /** Batas waktu bayar QR sejak checkout. */
    public const PAYMENT_WINDOW_MINUTES = 60;

    /** transaction_status Midtrans yang berarti pembayaran gagal / tidak jadi. */
    private const FAILED_GATEWAY_STATUSES = ['deny', 'cancel', 'expire', 'failure'];

    /** transaction_status Midtrans setelah lunas yang membatalkan pembayaran. */
    private const REVERSAL_GATEWAY_STATUSES = ['refund', 'partial_refund', 'chargeback', 'partial_chargeback'];

    /** Status Tripay yang berarti pembayaran tidak jadi. */
    private const TRIPAY_UNPAID_STATUSES = ['EXPIRED' => TopUpStatus::Expired, 'FAILED' => TopUpStatus::Failed];

    /** Tanpa 0/O/1/I/L supaya tidak salah baca saat pemain komplain. */
    private const CODE_ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    private const CODE_PREFIX = 'TOPUP-';

    private const CODE_LENGTH = 10;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'coin_amount' => 'integer',
            'price' => 'integer',
            'status' => TopUpStatus::class,
            'gateway' => PaymentGateway::class,
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'reversed_at' => 'datetime',
        ];
    }

    /**
     * Checkout paket: catat top up "Menunggu pembayaran". Transaksi di penyedia dibuat setelahnya oleh controller.
     */
    public static function checkout(Player $player, CoinPackage $package, PaymentGateway $gateway = PaymentGateway::Midtrans): self
    {
        return self::query()->create([
            'code' => self::generateUniqueCode(),
            'gateway' => $gateway,
            'gateway_mode' => $gateway->mode(),
            'player_id' => $player->id,
            'coin_package_id' => $package->id,
            'package_name' => $package->name,
            'coin_amount' => $package->coin_amount,
            'price' => $package->price,
            'status' => TopUpStatus::Pending,
            'expires_at' => now()->addMinutes(self::PAYMENT_WINDOW_MINUTES),
        ])->setRelation('player', $player);
    }

    /**
     * Checkout jumlah custom (tanpa paket): harga mengikuti kurs CustomCoinTopUp. Jumlahnya sudah divalidasi controller.
     */
    public static function checkoutCustom(Player $player, int $coins, PaymentGateway $gateway = PaymentGateway::Midtrans): self
    {
        return self::query()->create([
            'code' => self::generateUniqueCode(),
            'gateway' => $gateway,
            'gateway_mode' => $gateway->mode(),
            'player_id' => $player->id,
            'coin_package_id' => null,
            'package_name' => CustomCoinTopUp::PACKAGE_NAME,
            'coin_amount' => $coins,
            'price' => CustomCoinTopUp::current()->priceFor($coins),
            'status' => TopUpStatus::Pending,
            'expires_at' => now()->addMinutes(self::PAYMENT_WINDOW_MINUTES),
        ])->setRelation('player', $player);
    }

    /**
     * Ambil status terbaru dari penyedia tempat top up ini dibuat lalu terapkan. Bila transaksi tidak pernah
     * dibuat di penyedia dan batas waktunya lewat, top up ditandai kedaluwarsa.
     *
     * @throws PaymentGatewayException
     */
    public function syncWithGateway(): void
    {
        $applied = match ($this->gateway) {
            PaymentGateway::Tripay => $this->syncWithTripay(app(Tripay::class)),
            default => $this->syncWithMidtrans(app(MidtransSnap::class)),
        };

        if (! $applied && $this->isPending() && $this->isPastPaymentWindow()) {
            $this->transitionLocked(function (self $topUp): void {
                if ($topUp->isPending()) {
                    $topUp->status = TopUpStatus::Expired;
                }
            });
        }
    }

    /**
     * Terapkan status dari API Midtrans. Idempoten: aman dipanggil berkali-kali / urutan notifikasi terbalik.
     *
     * @param  array<string, mixed>  $gateway  respons Status API Midtrans
     */
    public function applyMidtransStatus(array $gateway): void
    {
        $this->transitionLocked(function (self $topUp) use ($gateway): void {
            if (($gateway['order_id'] ?? null) !== $topUp->code) {
                Log::warning('Midtrans: order_id tidak cocok.', ['top_up' => $topUp->code, 'gateway_order_id' => $gateway['order_id'] ?? null]);

                return;
            }

            $transactionStatus = strtolower((string) ($gateway['transaction_status'] ?? ''));
            $fraudStatus = strtolower((string) ($gateway['fraud_status'] ?? 'accept'));

            $topUp->gateway_status = $transactionStatus;
            $topUp->gateway_transaction_id = $gateway['transaction_id'] ?? $topUp->gateway_transaction_id;
            $topUp->payment_type = $gateway['payment_type'] ?? $topUp->payment_type;

            $isPaid = $transactionStatus === 'settlement' || ($transactionStatus === 'capture' && $fraudStatus === 'accept');

            if ($isPaid && (int) round((float) ($gateway['gross_amount'] ?? 0)) !== $topUp->price) {
                Log::critical('Midtrans: nominal dibayar tidak sama dengan harga top up. Coin tidak ditambahkan.', [
                    'top_up' => $topUp->code, 'price' => $topUp->price, 'gross_amount' => $gateway['gross_amount'] ?? null,
                ]);
                $topUp->note = 'Nominal dari Midtrans tidak cocok ('.($gateway['gross_amount'] ?? '-').'). Periksa manual.';

                return;
            }

            match (true) {
                $isPaid => $topUp->markPaid(),
                in_array($transactionStatus, self::FAILED_GATEWAY_STATUSES, true) && $topUp->status === TopUpStatus::Paid => $topUp->reverse(),
                in_array($transactionStatus, self::FAILED_GATEWAY_STATUSES, true) => $topUp->markUnpaid($transactionStatus === 'expire' ? TopUpStatus::Expired : TopUpStatus::Failed),
                in_array($transactionStatus, self::REVERSAL_GATEWAY_STATUSES, true) && $topUp->status === TopUpStatus::Paid => $topUp->reverse(),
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
        $this->transitionLocked(function (self $topUp) use ($gateway): void {
            if (($gateway['merchant_ref'] ?? null) !== $topUp->code) {
                Log::warning('Tripay: merchant_ref tidak cocok.', ['top_up' => $topUp->code, 'gateway_merchant_ref' => $gateway['merchant_ref'] ?? null]);

                return;
            }

            $status = strtoupper((string) ($gateway['status'] ?? ''));

            $topUp->gateway_status = strtolower($status);
            $topUp->gateway_transaction_id = $gateway['reference'] ?? $topUp->gateway_transaction_id;
            $topUp->payment_type = isset($gateway['payment_method']) ? strtolower((string) $gateway['payment_method']) : $topUp->payment_type;

            /** amount = yang dibayar pemain (harga + biaya yang dibebankan ke pemain, bila ada). */
            $paidForTopUp = (int) ($gateway['amount'] ?? 0) - (int) ($gateway['fee_customer'] ?? 0);

            if ($status === 'PAID' && $paidForTopUp !== $topUp->price) {
                Log::critical('Tripay: nominal dibayar tidak sama dengan harga top up. Coin tidak ditambahkan.', [
                    'top_up' => $topUp->code, 'price' => $topUp->price, 'amount' => $gateway['amount'] ?? null, 'fee_customer' => $gateway['fee_customer'] ?? null,
                ]);
                $topUp->note = 'Nominal dari Tripay tidak cocok ('.($gateway['amount'] ?? '-').'). Periksa manual.';

                return;
            }

            match (true) {
                $status === 'PAID' => $topUp->markPaid(),
                $status === 'REFUND' && $topUp->status === TopUpStatus::Paid => $topUp->reverse(),
                isset(self::TRIPAY_UNPAID_STATUSES[$status]) => $topUp->markUnpaid(self::TRIPAY_UNPAID_STATUSES[$status]),
                default => null,
            };
        });
    }

    public function isPending(): bool
    {
        return $this->status === TopUpStatus::Pending;
    }

    public function isPastPaymentWindow(): bool
    {
        return $this->expires_at->isPast();
    }

    /**
     * Pembayaran masih bisa dilanjutkan: belum lewat batas waktu, transaksinya sudah dibuat di penyedia,
     * dan dibuat dengan mode kunci (Sandbox/Production) yang sedang dipakai.
     */
    public function canBePaid(): bool
    {
        if (! $this->isPending() || $this->isPastPaymentWindow()) {
            return false;
        }

        return match ($this->gateway) {
            PaymentGateway::Tripay => filled($this->gateway_transaction_id) && (filled($this->qr_url) || filled($this->checkout_url))
                && $this->gateway_mode === PaymentGateway::Tripay->mode(),
            default => filled($this->snap_token) && app(MidtransSnap::class)->issuedRedirectUrl($this->snap_redirect_url),
        };
    }

    public function formattedPrice(): string
    {
        return CoinPackage::formatRupiah($this->price);
    }

    /**
     * @return BelongsTo<Player, $this>
     */
    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }

    /**
     * @return BelongsTo<CoinPackage, $this>
     */
    public function coinPackage(): BelongsTo
    {
        return $this->belongsTo(CoinPackage::class);
    }

    /**
     * @return MorphMany<CoinTransaction, $this>
     */
    public function coinTransactions(): MorphMany
    {
        return $this->morphMany(CoinTransaction::class, 'reference');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeLatestFirst(Builder $query): void
    {
        $query->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * Masih menunggu tapi batas waktunya sudah lewat — dicek ulang ke penyedia oleh scheduler.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAwaitingExpiryCheck(Builder $query): void
    {
        $query->where('status', TopUpStatus::Pending)->where('expires_at', '<', now());
    }

    public function getRouteKeyName(): string
    {
        return 'code';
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
            $topUp = self::query()->whereKey($this->id)->lockForUpdate()->firstOrFail();

            $callback($topUp);

            $topUp->save();
            $this->setRawAttributes($topUp->getAttributes(), true);
        });
    }

    /**
     * Lunas: tambahkan Coin sekali saja. Pembayaran yang datang setelah ditandai kedaluwarsa/gagal tetap dihitung.
     */
    private function markPaid(): void
    {
        if (in_array($this->status, [TopUpStatus::Paid, TopUpStatus::Reversed], true)) {
            return;
        }

        Player::lockWallet($this->player_id)
            ->applyCoinChange($this->coin_amount, CoinTransactionType::TopUp, "Top up {$this->package_name} ({$this->code})", $this);

        $this->status = TopUpStatus::Paid;
        $this->paid_at = now();
    }

    private function markUnpaid(TopUpStatus $status): void
    {
        if ($this->status !== TopUpStatus::Pending) {
            return;
        }

        $this->status = $status;
    }

    /**
     * Pembayaran dibatalkan setelah lunas (refund/chargeback/reversal): tarik kembali Coin semampu saldo.
     */
    private function reverse(): void
    {
        $wallet = Player::lockWallet($this->player_id);
        $deducted = min($this->coin_amount, $wallet->coin_balance);

        if ($deducted > 0) {
            $wallet->applyCoinChange(-$deducted, CoinTransactionType::TopUpReversal, "Top up {$this->code} dibatalkan {$this->gateway->label()} ({$this->gateway_status})", $this);
        }

        $this->status = TopUpStatus::Reversed;
        $this->reversed_at = now();

        if ($deducted < $this->coin_amount) {
            $shortfall = $this->coin_amount - $deducted;
            $this->note = "Saldo pemain kurang saat pembatalan: {$shortfall} Coin tidak bisa ditarik (sudah terpakai).";
            Log::warning("{$this->gateway->label()}: top up {$this->code} dibatalkan, {$shortfall} Coin sudah terpakai.");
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
