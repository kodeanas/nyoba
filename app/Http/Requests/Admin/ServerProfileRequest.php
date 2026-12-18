<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Profil server di Global Setting: nama, logo, alamat, tagline, dll.
 */
class ServerProfileRequest extends FormRequest
{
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
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'address.regex' => 'Alamat server hanya boleh huruf, angka, titik, dan strip, mis. play.evertalemc.net',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'address' => trim((string) $this->input('address')),
            'is_coming_soon' => $this->boolean('is_coming_soon'),
            'is_hidden' => $this->boolean('is_hidden'),
            'is_maintenance' => $this->boolean('is_maintenance'),
        ]);
    }
}
