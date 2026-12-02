<?php

namespace App;

/**
 * Jenis mutasi saldo Coin.
 */
enum CoinTransactionType: string
{
    case TopUp = 'top_up';
    case Purchase = 'purchase';
    case OrderRefund = 'order_refund';
    case TopUpReversal = 'top_up_reversal';

    public function label(): string
    {
        return match ($this) {
            self::TopUp => 'Top up',
            self::Purchase => 'Belanja',
            self::OrderRefund => 'Refund pesanan',
            self::TopUpReversal => 'Top up dibatalkan',
        };
    }
}
