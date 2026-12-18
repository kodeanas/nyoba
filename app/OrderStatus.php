<?php

namespace App;

/**
 * Status pesanan. AwaitingPayment = QR belum dibayar; Pending = sudah dibayar, sedang dikirim/diproses;
 * Rejected = ditolak admin setelah dibayar (uang dikembalikan manual); Cancelled = tidak dibayar sampai batas waktu.
 */
enum OrderStatus: string
{
    case AwaitingPayment = 'awaiting_payment';
    case Pending = 'pending';
    case Completed = 'completed';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::AwaitingPayment => 'Menunggu pembayaran',
            self::Pending => 'Dibayar · sedang diproses',
            self::Completed => 'Selesai',
            self::Rejected => 'Ditolak · refund manual',
            self::Cancelled => 'Dibatalkan · tidak dibayar',
        };
    }

    /**
     * Label singkat untuk tab filter admin.
     */
    public function shortLabel(): string
    {
        return match ($this) {
            self::AwaitingPayment => 'Belum dibayar',
            self::Pending => 'Perlu diproses',
            self::Completed => 'Selesai',
            self::Rejected => 'Ditolak',
            self::Cancelled => 'Dibatalkan',
        };
    }

    /**
     * Kelas warna badge status.
     */
    public function badgeClasses(): string
    {
        return match ($this) {
            self::AwaitingPayment => 'bg-frost-400/15 text-frost-300',
            self::Pending => 'bg-gold-500/15 text-gold-300',
            self::Completed => 'bg-emerald-500/15 text-emerald-400',
            self::Rejected => 'bg-red-500/15 text-red-300',
            self::Cancelled => 'bg-white/10 text-iron-300',
        };
    }

    /**
     * Pembayaran sudah diterima (uang masuk), apa pun hasil prosesnya.
     */
    public function isPaid(): bool
    {
        return in_array($this, [self::Pending, self::Completed, self::Rejected], true);
    }
}
