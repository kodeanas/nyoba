<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Kiriman terakhir plugin EvertaleWebStatistic per tipe. Hanya snapshot terbaru yang disimpan (belum ada riwayat).
 *
 * @property string $type
 * @property array<string, mixed> $payload
 * @property int $sent_at
 * @property Carbon $received_at
 */
#[Fillable(['type', 'payload', 'sent_at', 'received_at'])]
class WebBridgeSnapshot extends Model
{
    public const TYPE_STATUS = 'status';

    public const TYPE_ECONOMY = 'economy';

    protected $table = 'webbridge_snapshots';

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'type';

    protected $keyType = 'string';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'sent_at' => 'integer',
            'received_at' => 'datetime',
        ];
    }

    /**
     * Simpan kiriman bila tidak lebih tua dari yang sudah tersimpan (urutan datang bisa terbalik).
     *
     * @param  array<string, mixed>  $payload
     * @return bool false bila kiriman diabaikan karena lebih tua
     */
    public static function record(string $type, array $payload, int $sentAt): bool
    {
        return DB::transaction(function () use ($type, $payload, $sentAt): bool {
            $current = static::query()->lockForUpdate()->find($type);

            if ($current && $current->sent_at > $sentAt) {
                return false;
            }

            static::query()->updateOrCreate(
                ['type' => $type],
                ['payload' => $payload, 'sent_at' => $sentAt, 'received_at' => now()],
            );

            return true;
        });
    }
}
