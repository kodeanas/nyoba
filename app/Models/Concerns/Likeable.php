<?php

namespace App\Models\Concerns;

use App\Models\Like;
use App\Models\Player;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Bisa di-like pemain (1 akun = 1 like). Pakai withLikeState() untuk memuat likes_count + liked_by_player.
 */
trait Likeable
{
    /**
     * @return MorphMany<Like, $this>
     */
    public function likes(): MorphMany
    {
        return $this->morphMany(Like::class, 'likeable');
    }

    /**
     * Like / batal like. Mengembalikan true bila sekarang di-like.
     */
    public function toggleLikeBy(Player $player): bool
    {
        $deleted = $this->likes()->where('player_id', $player->id)->delete();

        if ($deleted > 0) {
            return false;
        }

        $this->likes()->firstOrCreate(['player_id' => $player->id]);

        return true;
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeWithLikeState(Builder $query, ?Player $player): void
    {
        $query->withCount('likes')
            ->withExists(['likes as liked_by_player' => fn (Builder $likes) => $likes->where('player_id', $player?->id ?? 0)]);
    }
}
