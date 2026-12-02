<?php

namespace App\Models;

use App\CommentBlockType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Pemain / IP yang tidak boleh berkomentar. Nickname disimpan huruf kecil, IP sebagai hash.
 */
#[Fillable(['type', 'value', 'label', 'reason'])]
class CommentBlock extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CommentBlockType::class,
        ];
    }

    public static function isBlocked(string $nickname, ?string $ipHash): bool
    {
        return static::query()
            ->where(fn ($query) => $query->where('type', CommentBlockType::Nickname)->where('value', mb_strtolower($nickname)))
            ->when($ipHash, fn ($query) => $query->orWhere(fn ($query) => $query->where('type', CommentBlockType::Ip)->where('value', $ipHash)))
            ->exists();
    }
}
