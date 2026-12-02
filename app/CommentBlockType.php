<?php

namespace App;

/**
 * Jenis blokir komentar: per nickname atau per IP (hash).
 */
enum CommentBlockType: string
{
    case Nickname = 'nickname';
    case Ip = 'ip';

    public function label(): string
    {
        return match ($this) {
            self::Nickname => 'Nickname',
            self::Ip => 'IP',
        };
    }
}
