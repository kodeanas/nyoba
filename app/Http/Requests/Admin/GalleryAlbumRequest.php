<?php

namespace App\Http\Requests\Admin;

use App\Http\Middleware\ResolveAdminServer;
use App\Models\GalleryAlbum;
use App\Models\Server;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class GalleryAlbumRequest extends FormRequest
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
        /** @var Server|null $server */
        $server = $this->attributes->get(ResolveAdminServer::REQUEST_ATTRIBUTE);

        /** @var GalleryAlbum|null $album */
        $album = $this->route('galleryAlbum');

        return [
            'name' => ['required', 'string', 'max:40'],
            'slug' => ['required', 'string', 'max:60', Rule::unique(GalleryAlbum::class)->where('server_id', $server?->id)->ignore($album?->id)],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'nama album', 'sort_order' => 'urutan'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['slug.unique' => 'Nama album ini sudah dipakai.'];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'slug' => Str::slug((string) $this->input('name')),
        ]);
    }
}
