<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\OrderDelivery;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Hapus data transaksi (pesanan + antrean pengirimannya), mis. data uji coba sebelum store dibuka.
 * Pemain, produk, dan pengaturan tidak ikut terhapus. Item yang sudah masuk ke game tidak ditarik.
 */
#[Signature('pesanan:reset
    {--sandbox : Hanya pesanan uji coba (mode Sandbox), pesanan Production tidak disentuh}
    {--force : Lewati konfirmasi (untuk skrip)}')]
#[Description('Hapus semua data transaksi (pesanan & pengiriman). Pakai --sandbox untuk menghapus pesanan uji coba saja')]
class ResetOrders extends Command
{
    /** Teks yang harus diketik untuk konfirmasi. */
    public const CONFIRMATION_WORD = 'HAPUS';

    public function handle(): int
    {
        $orders = $this->targetOrders();
        $total = (clone $orders)->count();

        if ($total === 0) {
            $this->components->info('Tidak ada pesanan yang perlu dihapus.');

            return self::SUCCESS;
        }

        $this->components->warn($this->option('sandbox') ? 'Pesanan uji coba (Sandbox) yang akan dihapus:' : 'SEMUA pesanan yang akan dihapus:');
        $this->table(['Status', 'Mode pembayaran', 'Jumlah', 'Total Rupiah'], (clone $orders)
            ->selectRaw('status, gateway_mode, COUNT(*) as total, SUM(price) as amount')
            ->groupBy('status', 'gateway_mode')
            ->get()
            ->map(fn (Order $row): array => [
                $row->status->label(),
                $row->gateway_mode ?? 'gratis',
                $row->total,
                'Rp'.number_format((int) $row->amount, 0, ',', '.'),
            ])
            ->all());
        $this->line('Pemain, produk, dan pengaturan tidak ikut terhapus. Item yang sudah masuk ke game tidak ditarik kembali.');

        if (! $this->option('force') && $this->ask('Ketik '.self::CONFIRMATION_WORD.' untuk menghapus '.$total.' pesanan') !== self::CONFIRMATION_WORD) {
            $this->components->info('Dibatalkan, tidak ada yang dihapus.');

            return self::FAILURE;
        }

        [$deletedOrders, $deletedDeliveries] = DB::transaction(function () use ($orders): array {
            $orderIds = (clone $orders)->pluck('id');
            $deletedDeliveries = 0;
            $deletedOrders = 0;

            foreach ($orderIds->chunk(500) as $chunk) {
                $deletedDeliveries += OrderDelivery::query()->whereIn('order_id', $chunk)->delete();
                $deletedOrders += Order::query()->whereKey($chunk)->delete();
            }

            return [$deletedOrders, $deletedDeliveries];
        });

        $this->components->info("{$deletedOrders} pesanan dan {$deletedDeliveries} pengiriman dihapus.");

        return self::SUCCESS;
    }

    /**
     * @return Builder<Order>
     */
    private function targetOrders(): Builder
    {
        return Order::query()->when($this->option('sandbox'), fn (Builder $query) => $query->where('gateway_mode', 'sandbox'));
    }
}
