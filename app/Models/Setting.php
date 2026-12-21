<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Once;

/**
 * Pengaturan global key-value (berlaku untuk semua server).
 * Semua nilai dimuat sekali per request (dipakai di layout setiap halaman).
 */
#[Fillable(['key', 'value'])]
class Setting extends Model
{
    /** Nomor WhatsApp admin format internasional tanpa "+", mis. 6281234567890. */
    public const WHATSAPP_ADMIN_NUMBER = 'whatsapp_admin_number';

    /** Kata terlarang di komentar (satu per baris). Komentar yang mengandungnya ditahan untuk ditinjau. */
    public const BANNED_WORDS = 'comment_banned_words';

    /** Nickname staff (satu per baris). Pemain lain tidak boleh berkomentar memakai nickname ini. */
    public const STAFF_NICKNAMES = 'staff_nicknames';

    /** Logo besar Evertale Network (halaman pilih server). */
    public const NETWORK_LOGO = 'network_logo_path';

    /** Logo kecil / ikon (navbar, favicon, panel admin). */
    public const NETWORK_ICON = 'network_icon_path';

    /** Judul & subjudul halaman pilih server. */
    public const LANDING_TITLE = 'landing_title';

    public const LANDING_SUBTITLE = 'landing_subtitle';

    /** Sosial media network. Kosong = tidak ditampilkan. */
    public const SOCIAL_DISCORD_URL = 'social_discord_url';

    /** Teks singkat Discord yang tampil di hero & header store, mis. "dsc.gg/evertale". */
    public const SOCIAL_DISCORD_LABEL = 'social_discord_label';

    public const SOCIAL_TIKTOK_URL = 'social_tiktok_url';

    public const SOCIAL_YOUTUBE_URL = 'social_youtube_url';

    public const SOCIAL_INSTAGRAM_URL = 'social_instagram_url';

    /** Penyedia pembayaran pesanan untuk checkout baru: "midtrans" / "tripay" (lihat App\PaymentGateway). */
    public const PAYMENT_GATEWAY = 'payment_gateway';

    /**
     * Tarif biaya QRIS untuk estimasi di analitik (pesanan yang biaya aslinya tidak tercatat, mis. Midtrans / pesanan lama).
     * Biaya = flat (Rupiah) + persen dari harga, dibulatkan ke atas.
     */
    public const PAYMENT_FEE_FLAT = 'payment_fee_flat';

    public const PAYMENT_FEE_PERCENT = 'payment_fee_percent';

    /** Maintenance keseluruhan: "1" = aktif. Pesan & perkiraan selesai (teks bebas) boleh kosong. */
    public const MAINTENANCE_ENABLED = 'maintenance_enabled';

    public const MAINTENANCE_MESSAGE = 'maintenance_message';

    public const MAINTENANCE_UNTIL = 'maintenance_until';

    /** Folder upload logo network. */
    public const IMAGE_DIRECTORY = 'branding';

    /** Nilai bawaan bila belum pernah diatur di admin. */
    public const DEFAULTS = [
        self::NETWORK_LOGO => 'images/logo-evertale.webp',
        self::NETWORK_ICON => 'images/logo-et.webp',
        self::LANDING_TITLE => 'Pilih server petualanganmu',
        self::LANDING_SUBTITLE => 'Empat server Minecraft Java & Bedrock Indonesia dalam satu network.',
        self::WHATSAPP_ADMIN_NUMBER => '6285855249767',
        self::PAYMENT_FEE_FLAT => '750',
        self::PAYMENT_FEE_PERCENT => '0.7',
    ];

    /**
     * Sosial media yang tampil di footer: key URL => [label, ikon].
     */
    public const SOCIAL_LINKS = [
        self::SOCIAL_DISCORD_URL => ['Discord', 'discord'],
        self::SOCIAL_TIKTOK_URL => ['TikTok', 'tiktok'],
        self::SOCIAL_YOUTUBE_URL => ['YouTube', 'youtube'],
        self::SOCIAL_INSTAGRAM_URL => ['Instagram', 'instagram'],
    ];

    /**
     * Nilai setting. Belum pernah diatur (null) = nilai bawaan; sengaja dikosongkan ("") = null.
     */
    public static function get(string $key, ?string $default = null): ?string
    {
        $value = static::allValues()[$key] ?? null;

        if ($value === null) {
            return $default ?? self::DEFAULTS[$key] ?? null;
        }

        return $value === '' ? null : $value;
    }

    /**
     * Nilai berisi daftar (dipisah baris baru atau koma), sudah dirapikan & tanpa duplikat.
     *
     * @return list<string>
     */
    public static function list(string $key): array
    {
        $items = preg_split('/[\r\n,]+/', (string) static::get($key)) ?: [];

        return array_values(array_unique(array_filter(array_map('trim', $items), fn (string $item): bool => $item !== '')));
    }

    public static function put(string $key, ?string $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);

        Once::flush();
    }

    /**
     * URL gambar dari setting berisi path (aset bawaan "images/..." atau hasil upload di disk public).
     */
    public static function imageUrl(string $key): ?string
    {
        $path = static::get($key);

        if (blank($path)) {
            return null;
        }

        return Product::isBundledImage($path) ? asset($path) : asset('storage/'.$path);
    }

    /**
     * Sosial media yang sudah diisi: list [label, ikon, url].
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    public static function socialLinks(): array
    {
        $links = [];

        foreach (self::SOCIAL_LINKS as $key => [$label, $icon]) {
            if ($url = static::get($key)) {
                $links[] = [$label, $icon, $url];
            }
        }

        return $links;
    }

    /**
     * @return array<string, string|null>
     */
    private static function allValues(): array
    {
        return once(fn (): array => static::query()->pluck('value', 'key')->all());
    }
}
