<?php

namespace App\Models;

use Database\Factories\PlayerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pemain store (1 nickname = 1 akun untuk semua server), dihubungkan ke UUID Minecraft lewat gerbang nickname.
 */
#[Fillable(['name', 'minecraft_uuid', 'edition'])]
class Player extends Model
{
    /** @use HasFactory<PlayerFactory> */
    use HasFactory;

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function editionLabel(): string
    {
        return $this->edition === 'bedrock' ? 'Bedrock Edition' : 'Java Edition';
    }
}
