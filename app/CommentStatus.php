<?php

namespace App;

/**
 * Status komentar berita: tampil, menunggu tinjauan admin (ditahan otomatis / dilaporkan), atau disembunyikan admin.
 */
enum CommentStatus: string
{
    case Visible = 'visible';
    case Pending = 'pending';
    case Hidden = 'hidden';

    public function label(): string
    {
        return match ($this) {
            self::Visible => 'Tampil',
            self::Pending => 'Perlu ditinjau',
            self::Hidden => 'Disembunyikan',
        };
    }
}
