<?php

namespace App\Http\Requests\Admin;

use App\CustomFieldType;
use App\DiscountType;
use App\FulfillmentMode;
use App\Http\Middleware\ResolveAdminServer;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Server;
use App\ProductDisplayType;
use App\ProductOption;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validasi produk. Kolom type_attributes mengikuti tipe tampilan kategori yang dipilih.
 */
class ProductRequest extends FormRequest
{
    private const HEX_COLOR = 'regex:/^#[0-9a-fA-F]{6}$/';

    private const LUCKPERMS_GROUP = 'regex:/^[a-z0-9_.-]+$/';

    private const MAX_IMAGE_KILOBYTES = 2048;

    private const MAX_CUSTOM_FIELDS = 6;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Product|null $product */
        $product = $this->route('product');

        return [
            'product_category_id' => [
                'required', 'integer',
                Rule::exists(ProductCategory::class, 'id')
                    ->where('server_id', $this->currentServer()->id)
                    ->whereIn('display_type', array_map(fn (ProductDisplayType $type): string => $type->value, ProductDisplayType::available())),
            ],
            'name' => ['required', 'string', 'max:60'],
            'slug' => [
                'required', 'string', 'max:70', 'alpha_dash:ascii',
                Rule::unique(Product::class)
                    ->where('product_category_id', $this->input('product_category_id'))
                    ->ignore($product?->id),
            ],
            'short_description' => ['nullable', 'string', 'max:160'],
            'badge' => ['nullable', 'string', 'max:30'],
            ...($this->usesDurationOptions() ? $this->durationPriceRules() : [
                'price_coins' => ['required', 'integer', 'min:1', 'max:1000000'],
                'discount_type' => ['nullable', Rule::enum(DiscountType::class)],
                'discount_value' => [
                    'nullable', 'required_with:discount_type', 'integer', 'min:1',
                    Rule::when($this->input('discount_type') === DiscountType::Percent->value, ['max:99']),
                    Rule::when($this->input('discount_type') === DiscountType::Fixed->value, ['lt:price_coins']),
                ],
                'duration_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
                'delivery_commands' => ['array', 'max:10', 'required_if:fulfillment_mode,'.FulfillmentMode::Automatic->value],
                'delivery_commands.*' => ['string', 'max:255'],
            ]),
            'benefits' => ['array', 'max:20'],
            'benefits.*' => ['string', 'max:120'],
            'fulfillment_mode' => ['required', Rule::enum(FulfillmentMode::class)],
            'requires_online' => ['boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['boolean'],
            'custom_fields' => ['array', 'max:'.self::MAX_CUSTOM_FIELDS],
            'custom_fields.*.label' => ['required', 'string', 'max:40', 'distinct:ignore_case'],
            'custom_fields.*.type' => ['required', Rule::enum(CustomFieldType::class)],
            'custom_fields.*.required' => ['boolean'],
            'custom_fields.*.placeholder' => ['nullable', 'string', 'max:60'],
            ...$this->typeAttributeRules(),
            ...$this->imageRules(),
        ];
    }

    /**
     * Harga, diskon, dan command per pilihan durasi kategori. Durasi yang harganya dikosongkan tidak dijual.
     *
     * @return array<string, array<mixed>>
     */
    private function durationPriceRules(): array
    {
        $rules = [];

        foreach ($this->durationOptionKeys() as $key) {
            $prefix = "duration_prices.{$key}";
            $discountType = $this->input("{$prefix}.discount_type");

            $rules["{$prefix}.price_coins"] = ['nullable', 'integer', 'min:1', 'max:1000000'];
            $rules["{$prefix}.discount_type"] = ['nullable', Rule::enum(DiscountType::class)];
            $rules["{$prefix}.discount_value"] = [
                'nullable', "required_with:{$prefix}.discount_type", 'integer', 'min:1',
                Rule::when($discountType === DiscountType::Percent->value, ['max:99']),
            ];
            $rules["{$prefix}.delivery_commands"] = ['array', 'max:10'];
            $rules["{$prefix}.delivery_commands.*"] = ['string', 'max:255'];
        }

        return $rules;
    }

    /**
     * Kategori terpilih memakai pilihan durasi (diatur di halaman kategori).
     */
    public function usesDurationOptions(): bool
    {
        return $this->durationOptionKeys() !== [];
    }

    /**
     * @return list<string>
     */
    public function durationOptionKeys(): array
    {
        return array_map(ProductOption::keyFor(...), $this->selectedCategory()?->durationOptionDays() ?? []);
    }

    /**
     * Kolom khusus per tipe. Hanya kolom tipe kategori terpilih yang ikut tersimpan.
     *
     * @return array<string, array<mixed>>
     */
    private function typeAttributeRules(): array
    {
        return match ($this->selectedDisplayType()) {
            ProductDisplayType::Currency => [
                'type_attributes.amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            ],
            ProductDisplayType::Rank => [
                'type_attributes.tier' => ['required', 'integer', 'min:1', 'max:99'],
                'type_attributes.color' => ['required', self::HEX_COLOR],
                'type_attributes.luckperms_group' => [
                    $this->selectedCategory()?->usesRankUpgrade() ? 'required' : 'nullable',
                    'string', 'max:64', self::LUCKPERMS_GROUP,
                ],
                'type_attributes.equivalent_groups' => ['array', 'max:10'],
                'type_attributes.equivalent_groups.*' => ['string', 'max:64', 'distinct', self::LUCKPERMS_GROUP],
            ],
            ProductDisplayType::Item => [
                'type_attributes.rarity' => ['required', Rule::in(Product::RARITIES)],
                'type_attributes.enchantments' => ['array', 'max:15'],
                'type_attributes.enchantments.*' => ['string', 'max:60'],
            ],
            ProductDisplayType::Cosmetic => [
                'type_attributes.tag_text' => ['required', 'string', 'max:30'],
                'type_attributes.color' => ['required', self::HEX_COLOR],
            ],
            default => [],
        };
    }

    /**
     * Upload gambar sesuai tipe (ikon/prefix rank, gambar item). Gambar lama tetap dipakai bila tidak di-upload ulang.
     *
     * @return array<string, array<mixed>>
     */
    private function imageRules(): array
    {
        $rules = [];

        foreach (array_keys($this->selectedDisplayType()?->imageFields() ?? []) as $key) {
            $rules["images.{$key}"] = ['nullable', 'image', 'mimes:png,jpg,jpeg,webp,gif', 'max:'.self::MAX_IMAGE_KILOBYTES];
            $rules["remove_images.{$key}"] = ['boolean'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'product_category_id' => 'kategori',
            'name' => 'nama produk',
            'slug' => 'slug URL',
            'short_description' => 'deskripsi singkat',
            'badge' => 'badge',
            'price_coins' => 'harga normal',
            'discount_type' => 'jenis diskon',
            'discount_value' => 'nilai diskon',
            'duration_days' => 'durasi',
            'benefits' => 'benefit',
            'benefits.*' => 'benefit',
            'delivery_commands' => 'command pengiriman',
            'delivery_commands.*' => 'command pengiriman',
            'duration_prices.*.price_coins' => 'harga',
            'duration_prices.*.discount_type' => 'jenis diskon',
            'duration_prices.*.discount_value' => 'nilai diskon',
            'duration_prices.*.delivery_commands' => 'command',
            'duration_prices.*.delivery_commands.*' => 'command',
            'fulfillment_mode' => 'cara pengiriman',
            'custom_fields' => 'isian form',
            'custom_fields.*.label' => 'nama isian',
            'custom_fields.*.type' => 'jenis isian',
            'custom_fields.*.placeholder' => 'contoh isian',
            'sort_order' => 'urutan',
            'type_attributes.amount' => 'jumlah Balance',
            'type_attributes.tier' => 'tingkat rank',
            'type_attributes.color' => 'warna',
            'type_attributes.luckperms_group' => 'grup LuckPerms',
            'type_attributes.equivalent_groups' => 'grup setara',
            'type_attributes.equivalent_groups.*' => 'grup setara',
            'images.icon_path' => 'ikon rank',
            'images.prefix_path' => 'gambar prefix',
            'type_attributes.rarity' => 'kelangkaan',
            'type_attributes.enchantments' => 'enchant',
            'type_attributes.enchantments.*' => 'enchant',
            'images.image_path' => 'gambar item',
            'type_attributes.tag_text' => 'teks tag',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'product_category_id.exists' => 'Pilih kategori yang ada di server ini.',
            'slug.unique' => 'Slug ini sudah dipakai produk lain di kategori yang sama.',
            'slug.alpha_dash' => 'Slug hanya boleh huruf, angka, strip (-), dan underscore (_).',
            'discount_value.required_with' => 'Isi nilai diskonnya.',
            'discount_value.lt' => 'Potongan harus lebih kecil dari harga normal.',
            'discount_value.max' => 'Diskon persen maksimal 99%.',
            'delivery_commands.required_if' => 'Isi minimal satu command supaya produk otomatis terkirim ke pemain.',
            'duration_prices.*.discount_value.required_with' => 'Isi nilai diskonnya.',
            'duration_prices.*.discount_value.max' => 'Diskon persen maksimal 99%.',
            'custom_fields.*.label.distinct' => 'Nama isian tidak boleh sama.',
            'custom_fields.max' => 'Maksimal '.self::MAX_CUSTOM_FIELDS.' isian form.',
            'type_attributes.color.regex' => 'Warna harus format hex, mis. #f8d045.',
            'type_attributes.luckperms_group.required' => 'Kategori ini memakai upgrade bayar selisih, jadi grup LuckPerms wajib diisi.',
            'type_attributes.luckperms_group.regex' => 'Nama grup hanya huruf kecil, angka, titik, strip, dan underscore.',
            'type_attributes.equivalent_groups.*.regex' => 'Nama grup hanya huruf kecil, angka, titik, strip, dan underscore.',
            'type_attributes.equivalent_groups.*.distinct' => 'Ada grup setara yang ditulis dua kali.',
            'images.*.image' => 'File harus berupa gambar.',
            'images.*.mimes' => 'Gambar harus PNG, JPG, WEBP, atau GIF.',
            'images.*.max' => 'Ukuran gambar maksimal 2 MB.',
        ];
    }

    /**
     * Textarea "satu per baris" diubah jadi array; slug otomatis dari nama; angka opsional kosong jadi null.
     */
    protected function prepareForValidation(): void
    {
        $typeAttributes = (array) $this->input('type_attributes', []);

        if (array_key_exists('luckperms_group', $typeAttributes)) {
            $typeAttributes['luckperms_group'] = filled($typeAttributes['luckperms_group']) ? mb_strtolower(trim((string) $typeAttributes['luckperms_group'])) : null;
        }

        if (array_key_exists('equivalent_groups', $typeAttributes)) {
            $typeAttributes['equivalent_groups'] = array_map(mb_strtolower(...), $this->splitLines($typeAttributes['equivalent_groups']));
        }

        if (array_key_exists('enchantments', $typeAttributes)) {
            $typeAttributes['enchantments'] = $this->splitLines($typeAttributes['enchantments']);
        }

        $this->merge([
            'slug' => Str::slug((string) ($this->input('slug') ?: $this->input('name'))),
            'benefits' => $this->splitLines($this->input('benefits')),
            'delivery_commands' => $this->splitLines($this->input('delivery_commands')),
            'discount_type' => $this->filled('discount_type') ? $this->input('discount_type') : null,
            'discount_value' => $this->filled('discount_type') && $this->filled('discount_value') ? $this->input('discount_value') : null,
            'duration_days' => $this->filled('duration_days') ? $this->input('duration_days') : null,
            'badge' => $this->filled('badge') ? trim((string) $this->input('badge')) : null,
            'is_active' => $this->boolean('is_active'),
            'requires_online' => $this->boolean('requires_online'),
            'custom_fields' => $this->customFieldRows(),
            'type_attributes' => $typeAttributes,
            'duration_prices' => $this->durationPriceRows(),
        ]);
    }

    /**
     * Baris harga per durasi: isian kosong jadi null, command "satu per baris" jadi array.
     *
     * @return array<string, array{price_coins: mixed, discount_type: mixed, discount_value: mixed, delivery_commands: list<string>}>
     */
    private function durationPriceRows(): array
    {
        $rows = [];

        foreach ((array) $this->input('duration_prices', []) as $key => $row) {
            $row = (array) $row;
            $hasDiscountType = filled($row['discount_type'] ?? null);

            $rows[(string) $key] = [
                'price_coins' => filled($row['price_coins'] ?? null) ? $row['price_coins'] : null,
                'discount_type' => $hasDiscountType ? $row['discount_type'] : null,
                'discount_value' => $hasDiscountType && filled($row['discount_value'] ?? null) ? $row['discount_value'] : null,
                'delivery_commands' => $this->splitLines($row['delivery_commands'] ?? null),
            ];
        }

        return $rows;
    }

    /**
     * Harga setelah diskon persen tidak boleh jadi 0 Coin.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $this->validateRankUpgradeIdentity($validator);
            },
            function (Validator $validator): void {
                if ($this->usesDurationOptions()) {
                    $this->validateDurationPrices($validator);

                    return;
                }

                $discountType = DiscountType::tryFrom((string) $this->input('discount_type'));

                if ($validator->errors()->hasAny(['price_coins', 'discount_value']) || $discountType === null) {
                    return;
                }

                $priceCoins = $this->integer('price_coins');

                if ($priceCoins - $discountType->discountCoins($priceCoins, $this->integer('discount_value')) < 1) {
                    $validator->errors()->add('discount_value', 'Harga setelah diskon minimal 1 Coin.');
                }
            },
        ];
    }

    /**
     * Minimal satu durasi diberi harga; diskon tidak boleh menghabiskan harga; produk otomatis wajib punya command
     * di setiap durasi yang dijual.
     */
    private function validateRankUpgradeIdentity(Validator $validator): void
    {
        $category = $this->selectedCategory();

        if ($category === null || ! $category->usesRankUpgrade() || $validator->errors()->has('type_attributes*')) {
            return;
        }

        /** @var Product|null $product */
        $product = $this->route('product');
        $otherRanks = $category->products()->when($product !== null, fn ($query) => $query->whereKeyNot($product->id))->get();
        $tier = $this->integer('type_attributes.tier');

        $sameTier = $otherRanks->first(fn (Product $other): bool => $other->rankTier() === $tier);
        if ($sameTier !== null) {
            $validator->errors()->add('type_attributes.tier', "Tingkat {$tier} sudah dipakai rank {$sameTier->name}. Upgrade butuh tingkat yang berbeda tiap rank.");
        }

        $groups = array_filter([$this->input('type_attributes.luckperms_group'), ...(array) $this->input('type_attributes.equivalent_groups', [])]);
        foreach ($otherRanks as $other) {
            $sharedGroups = array_intersect($groups, $other->luckPermsGroups());

            if ($sharedGroups !== []) {
                $validator->errors()->add('type_attributes.luckperms_group', 'Grup '.reset($sharedGroups)." sudah dipakai rank {$other->name}.");

                return;
            }
        }
    }

    private function validateDurationPrices(Validator $validator): void
    {
        $isAutomatic = $this->input('fulfillment_mode') === FulfillmentMode::Automatic->value;
        $hasPricedOption = false;

        foreach ($this->durationOptionKeys() as $key) {
            $prefix = "duration_prices.{$key}";

            if ($validator->errors()->hasAny(["{$prefix}.price_coins", "{$prefix}.discount_value"])) {
                $hasPricedOption = true;

                continue;
            }

            $priceCoins = (int) $this->input("{$prefix}.price_coins");

            if ($priceCoins < 1) {
                continue;
            }

            $hasPricedOption = true;
            $discountType = DiscountType::tryFrom((string) $this->input("{$prefix}.discount_type"));

            if ($discountType !== null && $priceCoins - $discountType->discountCoins($priceCoins, (int) $this->input("{$prefix}.discount_value")) < 1) {
                $validator->errors()->add("{$prefix}.discount_value", 'Harga setelah diskon minimal 1 Coin.');
            }

            if ($isAutomatic && $this->input("{$prefix}.delivery_commands") === []) {
                $validator->errors()->add("{$prefix}.delivery_commands", 'Isi minimal satu command untuk durasi ini.');
            }
        }

        if (! $hasPricedOption) {
            $validator->errors()->add('duration_prices', 'Isi harga minimal untuk satu durasi.');
        }
    }

    /**
     * Baris isian form custom dari admin; baris yang nama isiannya kosong diabaikan.
     *
     * @return list<array{label: string, type: mixed, required: bool, placeholder: string|null}>
     */
    private function customFieldRows(): array
    {
        $rows = [];

        foreach ((array) $this->input('custom_fields', []) as $row) {
            $label = trim((string) ($row['label'] ?? ''));

            if ($label === '') {
                continue;
            }

            $rows[] = [
                'label' => $label,
                'type' => $row['type'] ?? null,
                'required' => filter_var($row['required'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'placeholder' => filled($row['placeholder'] ?? null) ? trim((string) $row['placeholder']) : null,
            ];
        }

        return $rows;
    }

    /**
     * @return list<string>
     */
    private function splitLines(mixed $value): array
    {
        $lines = is_array($value) ? $value : preg_split('/\R/', (string) $value);

        return array_values(array_filter(array_map(fn (mixed $line): string => trim((string) $line), $lines), fn (string $line): bool => $line !== ''));
    }

    public function selectedDisplayType(): ?ProductDisplayType
    {
        return $this->selectedCategory()?->display_type;
    }

    /**
     * Kategori terpilih di server admin yang sedang dibuka (null bila tidak valid).
     */
    public function selectedCategory(): ?ProductCategory
    {
        return once(fn (): ?ProductCategory => $this->currentServer()->productCategories()
            ->whereKey($this->integer('product_category_id'))
            ->first());
    }

    private function currentServer(): Server
    {
        return $this->attributes->get(ResolveAdminServer::REQUEST_ATTRIBUTE);
    }
}
