<?php

namespace App\Http\Requests\Admin;

use App\Http\Middleware\ResolveAdminServer;
use App\Models\ProductCategory;
use App\Models\Server;
use App\ProductDisplayType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductCategoryRequest extends FormRequest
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
        /** @var Server $server */
        $server = $this->attributes->get(ResolveAdminServer::REQUEST_ATTRIBUTE);

        /** @var ProductCategory|null $category */
        $category = $this->route('productCategory');

        return [
            'name' => ['required', 'string', 'max:50'],
            'slug' => [
                'required', 'string', 'max:60', 'alpha_dash:ascii',
                Rule::unique(ProductCategory::class)
                    ->where('server_id', $server->id)
                    ->ignore($category?->id),
            ],
            'icon' => ['required', 'string', Rule::in(array_keys(ProductCategory::ICONS))],
            'display_type' => ['required', Rule::enum(ProductDisplayType::class)->only(ProductDisplayType::available())],
            'description' => ['nullable', 'string', 'max:300'],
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
            'name' => 'nama kategori',
            'slug' => 'slug URL',
            'icon' => 'ikon',
            'display_type' => 'tipe tampilan',
            'description' => 'deskripsi',
            'sort_order' => 'urutan',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'slug.unique' => 'Slug ini sudah dipakai kategori lain di server yang sama.',
            'slug.alpha_dash' => 'Slug hanya boleh huruf, angka, strip (-), dan underscore (_).',
            'display_type.enum' => 'Pilih tipe tampilan yang tersedia.',
        ];
    }

    /**
     * Slug otomatis dari nama bila dikosongkan; checkbox aktif dikonversi ke boolean.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'slug' => Str::slug((string) ($this->input('slug') ?: $this->input('name'))),
            'is_active' => $this->boolean('is_active'),
        ]);
    }
}
