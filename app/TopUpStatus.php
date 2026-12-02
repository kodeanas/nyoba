<?php

namespace App;

/**
 * Status top up Coin. Paid = Coin sudah masuk; Reversed = pembayaran dibatalkan/refund setelah lunas, Coin ditarik kembali.
 */
enum TopUpStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Expired = 'expired';
    case Failed = 'failed';
    case Reversed = 'reversed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu pembayaran',
            self::Paid => 'Berhasil',
            self::Expired => 'Kedaluwarsa',
            self::Failed => 'Gagal',
            self::Reversed => 'Dibatalkan · Coin ditarik',
        };
    }

    /**
     * Label singkat untuk tab filter admin.
     */
    public function shortLabel(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu',
            self::Paid => 'Berhasil',
            self::Expired => 'Kedaluwarsa',
            self::Failed => 'Gagal',
            self::Reversed => 'Dibatalkan',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pending => 'bg-gold-500/15 text-gold-300',
            self::Paid => 'bg-emerald-500/15 text-emerald-400',
            self::Expired => 'bg-white/5 text-iron-400',
            self::Failed, self::Reversed => 'bg-red-500/15 text-red-300',
        };
    }
}
