<?php

namespace App;

/**
 * Status pesanan. Kode pesanan "terpakai" = Completed; Rejected = Coin dikembalikan ke pemain.
 */
enum OrderStatus: string
{
    case Pending = 'pending';
    case Completed = 'completed';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu diproses',
            self::Completed => 'Selesai',
            self::Rejected => 'Ditolak · Coin dikembalikan',
        };
    }

    /**
     * Label singkat untuk tab filter admin.
     */
    public function shortLabel(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu',
            self::Completed => 'Selesai',
            self::Rejected => 'Ditolak',
        };
    }

    /**
     * Kelas warna badge status.
     */
    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pending => 'bg-gold-500/15 text-gold-300',
            self::Completed => 'bg-emerald-500/15 text-emerald-400',
            self::Rejected => 'bg-red-500/15 text-red-300',
        };
    }
}
