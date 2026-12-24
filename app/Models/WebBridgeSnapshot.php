<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Kiriman terakhir plugin EvertaleWebStatistic per server per tipe. Hanya snapshot terbaru yang disimpan (belum ada riwayat).
 *
 * @property int $server_id
 * @property string $type
 * @property array<string, mixed> $payload
 * @property int $sent_at
 * @property Carbon $received_at
 */
#[Fillable(['server_id', 'type', 'payload', 'sent_at', 'received_at'])]
class WebBridgeSnapshot extends Model
{
    public const TYPE_STATUS = 'status';

    public const TYPE_ECONOMY = 'economy';

    protected $table = 'webbridge_snapshots';

    public $timestamps = false;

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
    public static function record(Server $server, string $type, array $payload, int $sentAt): bool
    {
        return DB::transaction(function () use ($server, $type, $payload, $sentAt): bool {
            $current = static::query()->where('server_id', $server->id)->where('type', $type)->lockForUpdate()->first();

            if ($current && $current->sent_at > $sentAt) {
                return false;
            }

            static::query()->updateOrCreate(
                ['server_id' => $server->id, 'type' => $type],
                ['payload' => $payload, 'sent_at' => $sentAt, 'received_at' => now()],
            );

            return true;
        });
    }
}
