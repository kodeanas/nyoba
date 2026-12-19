<?php

namespace App;

use App\Models\Setting;
use Illuminate\Support\Carbon;

/**
 * Halaman legal network (berlaku untuk semua server). Isi bawaan ada di resources/views/legal/{slug}.md;
 * admin bisa menggantinya di Global Setting → Halaman legal. Nilai enum = slug URL.
 */
enum LegalPage: string
{
    case Terms = 'syarat-ketentuan';
    case Privacy = 'kebijakan-privasi';
    case Refund = 'kebijakan-refund';

    /** Tanggal teks bawaan terakhir disusun. */
    public const DEFAULT_UPDATED_AT = '2026-12-20';

    public function title(): string
    {
        return match ($this) {
            self::Terms => 'Syarat & Ketentuan',
            self::Privacy => 'Kebijakan Privasi',
            self::Refund => 'Refund Policy',
        };
    }

    /** Key setting isi Markdown buatan admin (kosong = pakai teks bawaan). */
    public function settingKey(): string
    {
        return 'legal_page_'.str_replace('-', '_', $this->value);
    }

    public function updatedAtSettingKey(): string
    {
        return $this->settingKey().'_updated_at';
    }

    /** Nama input di form admin. */
    public function inputName(): string
    {
        return $this->settingKey();
    }

    public function defaultBody(): string
    {
        return trim((string) file_get_contents(resource_path("views/legal/{$this->value}.md")));
    }

    public function body(): string
    {
        return Setting::get($this->settingKey()) ?? $this->defaultBody();
    }

    public function isCustomized(): bool
    {
        return Setting::get($this->settingKey()) !== null;
    }

    public function updatedAt(): Carbon
    {
        $timestamp = Setting::get($this->updatedAtSettingKey());

        return is_numeric($timestamp) ? Carbon::createFromTimestamp((int) $timestamp) : Carbon::parse(self::DEFAULT_UPDATED_AT);
    }

    /**
     * Simpan isi dari admin. Sama dengan teks bawaan atau kosong = kembali ke teks bawaan.
     * Tanggal pembaruan hanya berubah bila isinya benar-benar berubah.
     */
    public function saveBody(?string $markdown): void
    {
        $markdown = trim(str_replace("\r\n", "\n", (string) $markdown));
        $newBody = $markdown === '' ? $this->defaultBody() : $markdown;

        if ($newBody === $this->body()) {
            return;
        }

        Setting::put($this->settingKey(), $newBody === $this->defaultBody() ? null : $newBody);
        Setting::put($this->updatedAtSettingKey(), (string) now()->getTimestamp());
    }
}
