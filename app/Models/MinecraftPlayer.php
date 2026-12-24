<?php

namespace App\Models;

use Database\Factories\MinecraftPlayerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Pemain yang pernah join satu server menurut plugin server itu. Dipakai untuk memastikan nickname di store benar-benar ada di server.
 * Satu pemain bisa tercatat di beberapa server (UUID sama, grup LuckPerms berbeda per server).
 */
#[Fillable(['server_id', 'uuid', 'name', 'name_lower', 'is_bedrock', 'permanent_groups', 'groups_reported_at', 'first_join_at', 'last_seen_at'])]
class MinecraftPlayer extends Model
{
    /** @use HasFactory<MinecraftPlayerFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_bedrock' => 'boolean',
            'permanent_groups' => 'array',
            'groups_reported_at' => 'datetime',
            'first_join_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $player): void {
            if ($player->isDirty('name') && ! $player->isDirty('name_lower')) {
                $player->name_lower = mb_strtolower($player->name);
            }
        });
    }

    /**
     * @return BelongsTo<Server, $this>
     */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public static function findByName(Server $server, string $name): ?self
    {
        return static::query()->where('server_id', $server->id)->where('name_lower', mb_strtolower($name))->first();
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOnServer(Builder $query, Server $server): void
    {
        $query->where('server_id', $server->id);
    }

    /**
     * Simpan banyak pemain sekaligus (satu query upsert). Kiriman ulang hanya memperbarui baris yang ada, tidak pernah duplikat.
     * Nama yang kini dipakai UUID lain dilepas dari UUID lamanya (ganti nick, atau UUID pemain crack yang dihitung dari nama).
     *
     * Item yang membawa `groups` (grup LuckPerms permanen) ikut memperbarui permanent_groups; item tanpa `groups` tidak mengubahnya.
     *
     * @param  iterable<mixed>  $entries  item dari plugin: uuid, name, bedrock, firstJoin?, lastSeen?, groups?
     * @param  bool  $isFullSync  true = sinkron penuh (first_join_at ikut diperbarui); false = dari status (pemain sedang online)
     * @return int jumlah pemain valid yang disimpan
     */
    public static function upsertFromPlugin(Server $server, iterable $entries, bool $isFullSync): int
    {
        $now = now();
        $rows = [];
        $uuidByName = [];

        foreach ($entries as $entry) {
            $row = self::normalizeEntry($entry, $isFullSync, $now);

            if ($row === null) {
                continue;
            }

            $row = ['server_id' => $server->id, ...$row];

            // Satu UUID / satu nama hanya sekali per kiriman; entri terakhir yang dipakai.
            $previousUuid = $uuidByName[$row['name_lower']] ?? null;
            if ($previousUuid !== null && $previousUuid !== $row['uuid']) {
                unset($rows[$previousUuid]);
            }
            if (isset($rows[$row['uuid']])) {
                unset($uuidByName[$rows[$row['uuid']]['name_lower']]);
            }

            $rows[$row['uuid']] = $row;
            $uuidByName[$row['name_lower']] = $row['uuid'];
        }

        if ($rows === []) {
            return 0;
        }

        $updateColumns = ['name', 'name_lower', 'is_bedrock', 'last_seen_at', 'updated_at'];

        if ($isFullSync) {
            $updateColumns[] = 'first_join_at';
        }

        // Baris dengan & tanpa grup di-upsert terpisah supaya pemain tanpa `groups` tidak kehilangan data grupnya.
        $rowsWithGroups = array_values(array_filter($rows, fn (array $row): bool => array_key_exists('permanent_groups', $row)));
        $rowsWithoutGroups = array_values(array_filter($rows, fn (array $row): bool => ! array_key_exists('permanent_groups', $row)));

        DB::transaction(function () use ($server, $rowsWithGroups, $rowsWithoutGroups, $updateColumns): void {
            foreach ([[$rowsWithoutGroups, $updateColumns], [$rowsWithGroups, [...$updateColumns, 'permanent_groups', 'groups_reported_at']]] as [$groupRows, $columns]) {
                foreach (array_chunk($groupRows, 500) as $chunk) {
                    static::query()
                        ->where('server_id', $server->id)
                        ->whereIn('name_lower', array_column($chunk, 'name_lower'))
                        ->whereNotIn('uuid', array_column($chunk, 'uuid'))
                        ->update(['name_lower' => null]);

                    static::query()->upsert($chunk, ['server_id', 'uuid'], $columns);
                }
            }
        });

        return count($rows);
    }

    /**
     * Grup LuckPerms permanen (huruf kecil). Kosong bila plugin belum pernah melaporkan.
     *
     * @return list<string>
     */
    public function permanentGroups(): array
    {
        return array_values(array_filter($this->permanent_groups ?? [], is_string(...)));
    }

    /**
     * @return array{uuid: string, name: string, name_lower: string, is_bedrock: bool, first_join_at: ?Carbon, last_seen_at: ?Carbon, created_at: Carbon, updated_at: Carbon, permanent_groups?: string, groups_reported_at?: Carbon}|null
     */
    private static function normalizeEntry(mixed $entry, bool $isFullSync, Carbon $now): ?array
    {
        if (! is_array($entry)) {
            return null;
        }

        $uuid = is_string($entry['uuid'] ?? null) ? strtolower(trim($entry['uuid'])) : '';
        $name = is_string($entry['name'] ?? null) ? trim($entry['name']) : '';

        if ($uuid === '' || strlen($uuid) > 36 || $name === '' || mb_strlen($name) > 64) {
            return null;
        }

        $row = [
            'uuid' => $uuid,
            'name' => $name,
            'name_lower' => mb_strtolower($name),
            'is_bedrock' => filter_var($entry['bedrock'] ?? false, FILTER_VALIDATE_BOOLEAN) || str_starts_with($name, '.'),
            'first_join_at' => self::timestampOrNull($entry['firstJoin'] ?? null),
            'last_seen_at' => $isFullSync ? self::timestampOrNull($entry['lastSeen'] ?? null) : $now,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        if (array_key_exists('groups', $entry) && is_array($entry['groups'])) {
            $row['permanent_groups'] = json_encode(self::normalizeGroups($entry['groups']));
            $row['groups_reported_at'] = $now;
        }

        return $row;
    }

    /**
     * Nama grup huruf kecil, unik, maks 50 grup × 64 karakter.
     *
     * @param  array<mixed>  $groups
     * @return list<string>
     */
    private static function normalizeGroups(array $groups): array
    {
        $names = [];

        foreach ($groups as $group) {
            $name = is_string($group) ? mb_strtolower(trim($group)) : '';

            if ($name !== '' && mb_strlen($name) <= 64) {
                $names[$name] = true;
            }
        }

        return array_slice(array_keys($names), 0, 50);
    }

    private static function timestampOrNull(mixed $value): ?Carbon
    {
        return is_numeric($value) && $value > 0 ? Carbon::createFromTimestamp((int) $value) : null;
    }
}
