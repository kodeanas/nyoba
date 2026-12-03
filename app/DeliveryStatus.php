<?php

namespace App;

/**
 * Status pengiriman otomatis pesanan ke server Minecraft (ditarik plugin).
 * Waiting = menunggu server menarik; Sent = sudah diambil plugin, menunggu laporan; Cancelled = pesanan diproses manual/ditolak admin.
 */
enum DeliveryStatus: string
{
    case Waiting = 'waiting';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Waiting => 'Menunggu server',
            self::Sent => 'Sedang dikirim',
            self::Delivered => 'Berhasil dikirim',
            self::Failed => 'Gagal dikirim',
            self::Cancelled => 'Dibatalkan',
        };
    }

    /**
     * Keterangan untuk pemain di halaman pesanan.
     */
    public function playerMessage(): string
    {
        return match ($this) {
            self::Waiting => 'Menunggu server online. Pesananmu otomatis masuk begitu server menyala.',
            self::Sent => 'Sedang dikirim ke akun Minecraft-mu.',
            self::Delivered => 'Sudah masuk ke akun Minecraft-mu.',
            self::Failed => 'Pengiriman otomatis gagal. Admin sudah diberi tahu dan akan memprosesnya.',
            self::Cancelled => 'Pengiriman otomatis dibatalkan karena pesanan diproses admin.',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Waiting, self::Sent => 'bg-gold-500/15 text-gold-300',
            self::Delivered => 'bg-emerald-500/15 text-emerald-400',
            self::Failed => 'bg-red-500/15 text-red-300',
            self::Cancelled => 'bg-white/5 text-iron-400',
        };
    }
}
