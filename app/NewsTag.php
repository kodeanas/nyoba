<?php

namespace App;

/**
 * Label berita (tampil sebagai badge berwarna).
 */
enum NewsTag: string
{
    case Update = 'update';
    case Event = 'event';
    case Promo = 'promo';
    case Maintenance = 'maintenance';
    case Info = 'info';

    public function label(): string
    {
        return match ($this) {
            self::Update => 'Update',
            self::Event => 'Event',
            self::Promo => 'Promo',
            self::Maintenance => 'Maintenance',
            self::Info => 'Info',
        };
    }

    /**
     * Kelas Tailwind badge (statis supaya ikut ter-compile).
     */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Update => 'bg-amethyst-500 text-white',
            self::Event => 'bg-emerald-500 text-ink-950',
            self::Promo => 'bg-gold-400 text-ink-950',
            self::Maintenance => 'bg-jackal-500 text-white',
            self::Info => 'bg-slate-500 text-white',
        };
    }
}
