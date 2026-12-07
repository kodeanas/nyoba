<?php

namespace App\Models;

use App\CoinTransactionType;
use App\CustomCoinTopUp;
use App\Exceptions\MidtransException;
use App\Services\MidtransSnap;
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
 * Top up Coin lewat Midtrans Snap (QRIS). Coin HANYA ditambahkan dari status yang sudah diverifikasi ke API Midtrans
 * (notifikasi webhook / cek status), tidak pernah dari callback browser.
 */
#[Fillable([
    'code', 'player_id', 'coin_package_id', 'package_name', 'coin_amount', 'price', 'status',
    'snap_token', 'snap_redirect_url', 'gateway_transaction_id', 'gateway_status', 'payment_type',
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
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'reversed_at' => 'datetime',
        ];
    }

    /**
     * Checkout paket: catat top up "Menunggu pembayaran". Token Snap diminta setelahnya oleh controller.
     */
    public static function checkout(Player $player, CoinPackage $package): self
    {
        return self::query()->create([
            'code' => self::generateUniqueCode(),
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
    public static function checkoutCustom(Player $player, int $coins): self
    {
        return self::query()->create([
            'code' => self::generateUniqueCode(),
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
     * Ambil status terbaru dari Midtrans lalu terapkan. Bila transaksi tidak pernah dibuat di Midtrans
     * dan batas waktunya lewat, top up ditandai kedaluwarsa.
     *
     * @throws MidtransException
     */
    public function syncWithGateway(MidtransSnap $midtrans): void
    {
        $status = $midtrans->fetchStatus($this->code);

        if ($status !== null) {
            $this->applyGatewayStatus($status);

            return;
        }

        if ($this->isPending() && $this->isPastPaymentWindow()) {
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
    public function applyGatewayStatus(array $gateway): void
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
                in_array($transactionStatus, self::FAILED_GATEWAY_STATUSES, true) => $topUp->markUnpaid($transactionStatus),
                in_array($transactionStatus, self::REVERSAL_GATEWAY_STATUSES, true) && $topUp->status === TopUpStatus::Paid => $topUp->reverse(),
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
     * Popup pembayaran masih bisa dibuka.
     */
    public function canBePaid(): bool
    {
        return $this->isPending() && filled($this->snap_token) && ! $this->isPastPaymentWindow();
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
     * Masih menunggu tapi batas waktunya sudah lewat — dicek ulang ke Midtrans oleh scheduler.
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

    private function markUnpaid(string $transactionStatus): void
    {
        if ($this->status !== TopUpStatus::Pending) {
            return;
        }

        $this->status = $transactionStatus === 'expire' ? TopUpStatus::Expired : TopUpStatus::Failed;
    }

    /**
     * Pembayaran dibatalkan setelah lunas (refund/chargeback/reversal): tarik kembali Coin semampu saldo.
     */
    private function reverse(): void
    {
        $wallet = Player::lockWallet($this->player_id);
        $deducted = min($this->coin_amount, $wallet->coin_balance);

        if ($deducted > 0) {
            $wallet->applyCoinChange(-$deducted, CoinTransactionType::TopUpReversal, "Top up {$this->code} dibatalkan Midtrans ({$this->gateway_status})", $this);
        }

        $this->status = TopUpStatus::Reversed;
        $this->reversed_at = now();

        if ($deducted < $this->coin_amount) {
            $shortfall = $this->coin_amount - $deducted;
            $this->note = "Saldo pemain kurang saat pembatalan: {$shortfall} Coin tidak bisa ditarik (sudah terpakai).";
            Log::warning("Midtrans: top up {$this->code} dibatalkan, {$shortfall} Coin sudah terpakai.");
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
