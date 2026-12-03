<?php

namespace App\Models;

use App\CoinTransactionType;
use Database\Factories\PlayerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Pemain store sekaligus dompet Coin (1 nickname = 1 dompet untuk semua server).
 */
#[Fillable(['name', 'minecraft_uuid', 'edition', 'coin_balance'])]
class Player extends Model
{
    /** @use HasFactory<PlayerFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'coin_balance' => 'integer',
        ];
    }

    /**
     * Ambil dompet dengan row lock. Wajib dipanggil di dalam DB::transaction sebelum mengubah saldo.
     */
    public static function lockWallet(int $playerId): self
    {
        return self::query()->whereKey($playerId)->lockForUpdate()->firstOrFail();
    }

    /**
     * Ubah saldo dan catat mutasinya. Panggil pada dompet hasil lockWallet() di dalam transaksi database.
     *
     * @throws LogicException saldo akan minus
     */
    public function applyCoinChange(int $amount, CoinTransactionType $type, string $description, ?Model $reference = null): CoinTransaction
    {
        $newBalance = $this->coin_balance + $amount;

        if ($newBalance < 0) {
            throw new LogicException("Saldo Coin {$this->name} tidak boleh minus.");
        }

        $this->update(['coin_balance' => $newBalance]);

        return $this->coinTransactions()->create([
            'amount' => $amount,
            'balance_after' => $newBalance,
            'type' => $type,
            'description' => $description,
            'reference_type' => $reference?->getMorphClass(),
            'reference_id' => $reference?->getKey(),
        ]);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * @return HasMany<CoinTopUp, $this>
     */
    public function coinTopUps(): HasMany
    {
        return $this->hasMany(CoinTopUp::class);
    }

    /**
     * @return HasMany<CoinTransaction, $this>
     */
    public function coinTransactions(): HasMany
    {
        return $this->hasMany(CoinTransaction::class);
    }

    public function editionLabel(): string
    {
        return $this->edition === 'bedrock' ? 'Bedrock Edition' : 'Java Edition';
    }
}
