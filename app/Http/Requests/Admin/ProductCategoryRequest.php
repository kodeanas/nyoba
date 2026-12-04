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
use Illuminate\Validation\Validator;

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
            'duration_options' => ['nullable', 'array', 'max:'.ProductCategory::MAX_DURATION_OPTIONS],
            'duration_options.*' => ['nullable', 'integer', 'min:1', 'max:3650', 'distinct'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * Pilihan durasi harus minimal 2 (mis. 30 hari + Permanen). Satu pilihan saja sama dengan produk biasa.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $options = (array) $this->input('duration_options', []);

                if (count($options) === 1 && ! $validator->errors()->has('duration_options*')) {
                    $validator->errors()->add('duration_options', 'Isi minimal 2 pilihan durasi, atau kosongkan semuanya untuk mematikan.');
                }
            },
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
            'duration_options.max' => 'Maksimal '.ProductCategory::MAX_DURATION_OPTIONS.' pilihan durasi.',
            'duration_options.*.integer' => 'Durasi harus berupa angka hari, dipisah koma. Contoh: 30, 60, 90.',
            'duration_options.*.min' => 'Durasi minimal 1 hari.',
            'duration_options.*.max' => 'Durasi maksimal 3650 hari.',
            'duration_options.*.distinct' => 'Ada durasi yang ditulis dua kali.',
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
            'duration_options' => $this->durationOptionsFromForm(),
        ]);
    }

    /**
     * Form: daftar hari dipisah koma ("30, 60") + centang "Permanen". Disimpan sebagai [30, 60, null], atau null bila kosong.
     *
     * @return list<int|string|null>|null
     */
    private function durationOptionsFromForm(): ?array
    {
        $tokens = preg_split('/[\s,;]+/', trim((string) $this->input('duration_days_list')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $options = array_map(fn (string $token): int|string => ctype_digit($token) ? (int) $token : $token, $tokens);

        if ($this->boolean('has_permanent_option')) {
            $options[] = null;
        }

        return $options === [] ? null : $options;
    }
}
