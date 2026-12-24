<?php

namespace App\Http\Requests\Admin;

use App\Models\Server;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Profil server di Global Setting: nama, logo, alamat, tagline, dll., plus tampilan website server
 * (warna utama, ikon, background hero gambar/video, kegelapan overlay hero).
 */
class ServerProfileRequest extends FormRequest
{
    public const HERO_IMAGE_MAX_KB = 4096;

    /** Batas upload PHP di Docker 10 MB per file (docker/php.ini). */
    public const HERO_VIDEO_MAX_KB = 10240;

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
            'name' => ['required', 'string', 'max:40'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp,gif', 'max:2048'],
            'address' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9.-]+(:[0-9]{1,5})?$/'],
            'bedrock_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'versions' => ['nullable', 'string', 'max:40'],
            'modes' => ['nullable', 'string', 'max:60'],
            'tagline' => ['nullable', 'string', 'max:120'],
            'subtitle' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_coming_soon' => ['boolean'],
            'is_hidden' => ['boolean'],
            'is_maintenance' => ['boolean'],
            'maintenance_message' => ['nullable', 'string', 'max:300'],
            'maintenance_until' => ['nullable', 'string', 'max:60'],
            'theme_color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'theme_color_reset' => ['boolean'],
            'icon' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp,gif', 'max:1024'],
            'icon_reset' => ['boolean'],
            'hero_image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:'.self::HERO_IMAGE_MAX_KB],
            'hero_image_reset' => ['boolean'],
            'hero_video' => ['nullable', 'file', 'mimetypes:video/mp4,video/webm', 'max:'.self::HERO_VIDEO_MAX_KB],
            'hero_video_reset' => ['boolean'],
            'hero_overlay' => ['required', 'integer', 'min:0', 'max:90'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama server',
            'logo' => 'logo',
            'address' => 'alamat server',
            'bedrock_port' => 'port Bedrock',
            'versions' => 'versi',
            'modes' => 'mode permainan',
            'tagline' => 'tagline',
            'subtitle' => 'subjudul',
            'description' => 'deskripsi',
            'maintenance_message' => 'pesan maintenance',
            'maintenance_until' => 'perkiraan selesai',
            'theme_color' => 'warna utama',
            'icon' => 'ikon',
            'hero_image' => 'gambar background hero',
            'hero_video' => 'video background hero',
            'hero_overlay' => 'kegelapan overlay',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'address.regex' => 'Alamat server hanya boleh huruf, angka, titik, dan strip, mis. play.evertalemc.net',
            'theme_color.regex' => 'Warna harus kode hex 6 digit, mis. #e65454.',
            'hero_video.mimetypes' => 'Video harus MP4 atau WebM.',
            'hero_video.max' => 'Video maksimal 10 MB. Pendekkan durasinya atau kecilkan resolusinya.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'address' => trim((string) $this->input('address')),
            'is_coming_soon' => $this->boolean('is_coming_soon'),
            'is_hidden' => $this->boolean('is_hidden'),
            'is_maintenance' => $this->boolean('is_maintenance'),
            'theme_color_reset' => $this->boolean('theme_color_reset'),
            'icon_reset' => $this->boolean('icon_reset'),
            'hero_image_reset' => $this->boolean('hero_image_reset'),
            'hero_video_reset' => $this->boolean('hero_video_reset'),
            'hero_overlay' => $this->input('hero_overlay', Server::DEFAULT_HERO_OVERLAY),
        ]);
    }
}
