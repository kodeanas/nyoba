<?php

namespace App;

/**
 * Cara produk dikirim ke pemain setelah dibayar.
 */
enum FulfillmentMode: string
{
    /** Command dijalankan server otomatis. */
    case Automatic = 'automatic';

    /** Produk custom: pemain kirim kode pesanan ke WhatsApp admin, admin yang memproses. */
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Automatic => 'Otomatis',
            self::Manual => 'Custom (diproses admin)',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Automatic => 'Command pengiriman dijalankan server setelah pembelian.',
            self::Manual => 'Pemain mengisi form, bayar, lalu kirim kode pesanan ke WhatsApp admin.',
        };
    }
}
