<?php

namespace App\Http\Requests\Admin;

use App\BannerTone;
use App\Models\PromoBanner;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PromoBannerRequest extends FormRequest
{
    /** Link tombol: alamat di website ini (/…), anchor (#…), atau URL lengkap http(s)://… */
    private const CTA_URL_PATTERN = '/^(https?:\/\/[^\s]+|\/[^\s]*|#[^\s]*)$/i';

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
            'badge_text' => ['nullable', 'string', 'max:40'],
            'badge_icon' => ['nullable', 'string', Rule::in(array_keys(PromoBanner::BADGE_ICONS))],
            'badge_tone' => ['required', Rule::enum(BannerTone::class)],
            'title' => ['required', 'string', 'max:60'],
            'highlight' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:200'],
            'cta_label' => ['nullable', 'required_with:cta_url', 'string', 'max:30'],
            'cta_url' => ['nullable', 'required_with:cta_label', 'string', 'max:255', 'regex:'.self::CTA_URL_PATTERN],
            'tone' => ['required', Rule::enum(BannerTone::class)],
            'image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp,gif', 'max:2048'],
            'remove_image' => ['boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'badge_text' => 'teks badge',
            'badge_icon' => 'ikon badge',
            'badge_tone' => 'warna badge',
            'title' => 'judul',
            'highlight' => 'teks sorotan',
            'description' => 'deskripsi',
            'cta_label' => 'teks tombol',
            'cta_url' => 'link tombol',
            'tone' => 'warna tema',
            'image' => 'gambar',
            'starts_at' => 'mulai tayang',
            'ends_at' => 'selesai tayang',
            'sort_order' => 'urutan',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cta_url.regex' => 'Link harus diawali / (halaman di website ini), # (bagian halaman), atau http(s):// (situs lain).',
            'cta_label.required_with' => 'Isi teks tombol, atau kosongkan link supaya tombol tidak tampil.',
            'cta_url.required_with' => 'Isi link tujuan tombol, atau kosongkan teks tombol supaya tombol tidak tampil.',
            'ends_at.after' => 'Waktu selesai harus setelah waktu mulai.',
        ];
    }

    /**
     * Teks dirapikan; checkbox dikonversi ke boolean; ikon kosong = tanpa ikon.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'cta_url' => trim((string) $this->input('cta_url')) ?: null,
            'badge_icon' => $this->input('badge_icon') ?: null,
            'is_active' => $this->boolean('is_active'),
            'remove_image' => $this->boolean('remove_image'),
        ]);
    }
}
