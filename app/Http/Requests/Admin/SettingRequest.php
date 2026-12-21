<?php

namespace App\Http\Requests\Admin;

use App\LegalPage;
use App\PaymentGateway;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Global Setting. Tiap tab mengirim isiannya sendiri; kolom yang tidak dikirim tidak diubah.
 * Nomor WhatsApp dinormalisasi ke format wa.me (62…), mis. "0812-3456-7890" → "6281234567890".
 */
class SettingRequest extends FormRequest
{
    /** Isi halaman legal (Markdown). Kolom settings.value bertipe TEXT (64 KB). */
    public const LEGAL_PAGE_MAX_LENGTH = 30000;

    /** Pola link sosial media: harus URL lengkap http(s). */
    private const URL_RULES = ['nullable', 'string', 'max:255', 'url:http,https'];

    private const IMAGE_RULES = ['nullable', 'image', 'mimes:png,jpg,jpeg,webp,gif', 'max:2048'];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'whatsapp_admin_number' => ['nullable', 'string', 'regex:/^62[0-9]{8,13}$/'],
            'staff_nicknames' => ['nullable', 'string', 'max:1000'],
            'banned_words' => ['nullable', 'string', 'max:5000'],
            'network_logo' => self::IMAGE_RULES,
            'network_icon' => self::IMAGE_RULES,
            'reset_network_logo' => ['boolean'],
            'reset_network_icon' => ['boolean'],
            'landing_title' => ['sometimes', 'required', 'string', 'max:80'],
            'landing_subtitle' => ['nullable', 'string', 'max:160'],
            'social_discord_url' => self::URL_RULES,
            'social_discord_label' => ['nullable', 'string', 'max:40'],
            'social_tiktok_url' => self::URL_RULES,
            'social_youtube_url' => self::URL_RULES,
            'social_instagram_url' => self::URL_RULES,
            'payment_gateway' => ['sometimes', 'required', Rule::enum(PaymentGateway::class)],
            'payment_fee_flat' => ['sometimes', 'required', 'integer', 'min:0', 'max:100000'],
            'payment_fee_percent' => ['sometimes', 'required', 'numeric', 'min:0', 'max:20', 'decimal:0,2'],
            'maintenance_enabled' => ['sometimes', 'in:0,1'],
            'maintenance_message' => ['nullable', 'string', 'max:300'],
            'maintenance_until' => ['nullable', 'string', 'max:60'],
            ...collect(LegalPage::cases())->mapWithKeys(fn (LegalPage $page): array => [$page->inputName() => ['nullable', 'string', 'max:'.self::LEGAL_PAGE_MAX_LENGTH]])->all(),
        ];
    }

    /**
     * Penyedia pembayaran yang kuncinya belum diisi tidak boleh diaktifkan (checkout pemain akan gagal).
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $gateway = PaymentGateway::tryFrom((string) $this->input('payment_gateway'));

                if ($gateway !== null && ! $validator->errors()->has('payment_gateway') && ! $gateway->isConfigured()) {
                    $validator->errors()->add('payment_gateway', "Kunci {$gateway->label()} belum diisi di .env, jadi belum bisa dipakai.");
                }
            },
        ];
    }

    /**
     * Isian daftar (satu per baris / dipisah koma) dirapikan jadi satu item per baris, tanpa duplikat.
     */
    public function listValue(string $field): ?string
    {
        $items = preg_split('/[\r\n,]+/', (string) $this->validated($field)) ?: [];
        $items = array_values(array_unique(array_filter(array_map('trim', $items), fn (string $item): bool => $item !== '')));

        return $items === [] ? null : implode("\n", $items);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'whatsapp_admin_number' => 'nomor WhatsApp admin',
            'network_logo' => 'logo network',
            'network_icon' => 'logo kecil',
            'landing_title' => 'judul',
            'landing_subtitle' => 'subjudul',
            'social_discord_url' => 'link Discord',
            'social_discord_label' => 'teks Discord',
            'social_tiktok_url' => 'link TikTok',
            'social_youtube_url' => 'link YouTube',
            'social_instagram_url' => 'link Instagram',
            'payment_gateway' => 'penyedia pembayaran',
            'payment_fee_flat' => 'biaya tetap',
            'payment_fee_percent' => 'persentase biaya',
            'maintenance_message' => 'pesan maintenance',
            'maintenance_until' => 'perkiraan selesai',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'whatsapp_admin_number.regex' => 'Nomor WhatsApp tidak valid. Contoh: 0812 3456 7890 atau +62 812 3456 7890.',
            'social_*.url' => 'Link harus lengkap, diawali https://',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'reset_network_logo' => $this->boolean('reset_network_logo'),
            'reset_network_icon' => $this->boolean('reset_network_icon'),
        ]);

        if ($this->has('payment_fee_percent')) {
            $this->merge(['payment_fee_percent' => str_replace(',', '.', trim((string) $this->input('payment_fee_percent')))]);
        }

        if (! $this->has('whatsapp_admin_number')) {
            return;
        }

        $digits = preg_replace('/\D+/', '', (string) $this->input('whatsapp_admin_number'));

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        $this->merge(['whatsapp_admin_number' => $digits === '' ? null : $digits]);
    }
}
