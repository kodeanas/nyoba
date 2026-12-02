<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Laporan pemain atas sebuah komentar (1 pemain = 1 laporan per komentar).
 */
#[Fillable(['news_comment_id', 'player_id'])]
class NewsCommentReport extends Model
{
    //
}
