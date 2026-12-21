<?php

namespace App\Http\Requests\Admin;

use App\CustomFieldType;
use App\DiscountType;
use App\FulfillmentMode;
use App\Http\Middleware\ResolveAdminServer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Server;
use App\ProductDisplayType;
use App\ProductOption;
use App\Rupiah;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validasi produk. Kolom type_attributes mengikuti tipe tampilan kategori yang dipilih.
 */
class ProductRequest extends FormRequest
{
    private const HEX_COLOR = 'regex:/^#[0-9a-fA-F]{6}$/';

    public const MAX_BUNDLE_ITEMS = 10;

    private const LUCKPERMS_GROUP = 'regex:/^[a-z0-9_.-]+$/';

    private const MAX_IMAGE_KILOBYTES = 2048;

    /** Jumlah gambar per produk (di luar ikon & prefix rank). */
    public const MAX_IMAGES = 8;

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
                'price' => ['required', 'integer', 'min:'.Order::MINIMUM_PAYMENT, 'max:'.Order::MAXIMUM_PAYMENT],
                'discount_type' => ['nullable', Rule::enum(DiscountType::class)],
                'discount_value' => [
                    'nullable', 'required_with:discount_type', 'integer', 'min:1',
                    Rule::when($this->input('discount_type') === DiscountType::Percent->value, ['max:99']),
                    Rule::when($this->input('discount_type') === DiscountType::Fixed->value, ['lt:price']),
                ],
                'duration_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
                'delivery_commands' => ['array', 'max:10', Rule::requiredIf(fn (): bool => ! $this->isBundle() && $this->input('fulfillment_mode') === FulfillmentMode::Automatic->value)],
                'delivery_commands.*' => ['string', 'max:255'],
            ]),
            'benefits' => ['array', 'max:20'],
            'benefits.*' => ['string', 'max:120'],
            'fulfillment_mode' => ['required', Rule::enum(FulfillmentMode::class)],
            'requires_online' => ['boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['boolean'],
            'is_featured' => ['boolean'],
            'available_from' => ['nullable', 'date'],
            'available_until' => ['nullable', 'date', Rule::when($this->filled('available_from'), ['after:available_from'])],
            'purchase_limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'custom_fields' => ['array'],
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

            $rules["{$prefix}.price"] = ['nullable', 'integer', 'min:'.Order::MINIMUM_PAYMENT, 'max:'.Order::MAXIMUM_PAYMENT];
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
        return ! $this->isBundle() && $this->durationOptionKeys() !== [];
    }

    public function isBundle(): bool
    {
        return $this->selectedDisplayType() === ProductDisplayType::Bundle;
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
            ProductDisplayType::Currency => $this->boolean('type_attributes.custom_amount') ? [
                'type_attributes.custom_amount' => ['boolean'],
                'type_attributes.balance_per_thousand' => ['required', 'integer', 'min:1', 'max:1000000000'],
                'type_attributes.min_price' => ['required', 'integer', 'min:'.Order::MINIMUM_PAYMENT, 'max:'.Order::MAXIMUM_PAYMENT],
                'type_attributes.max_price' => ['required', 'integer', 'gte:type_attributes.min_price', 'max:'.Order::MAXIMUM_PAYMENT],
            ] : [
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
            ProductDisplayType::Bundle => [
                'type_attributes.items' => ['required', 'array', 'min:2', 'max:'.self::MAX_BUNDLE_ITEMS],
                'type_attributes.items.*.product_id' => ['required', 'integer', 'distinct'],
                'type_attributes.items.*.option' => ['required', 'string', 'max:20'],
                'type_attributes.credits_owned_rank' => ['boolean'],
            ],
            ProductDisplayType::Cosmetic => [
                'type_attributes.tag_text' => ['required', 'string', 'max:30'],
                'type_attributes.color' => ['required', self::HEX_COLOR],
            ],
            default => [],
        };
    }

    /**
     * Gambar produk (urutannya di image_order) dan gambar khusus tipe (ikon/prefix rank).
     *
     * @return array<string, array<mixed>>
     */
    private function imageRules(): array
    {
        $rules = [
            'gallery_images' => ['array'],
            'gallery_images.*' => ['image', 'mimes:png,jpg,jpeg,webp,gif', 'max:'.self::MAX_IMAGE_KILOBYTES],
            'image_order' => ['array'],
            'image_order.*' => ['nullable', 'string', 'max:255'],
        ];

        foreach (array_keys($this->selectedDisplayType()?->imageFields() ?? []) as $key) {
            $rules["images.{$key}"] = ['nullable', 'image', 'mimes:png,jpg,jpeg,webp,gif', 'max:'.self::MAX_IMAGE_KILOBYTES];
            $rules["remove_images.{$key}"] = ['boolean'];
        }

        return $rules;
    }

    /**
     * Gambar produk sesuai urutan di form: path gambar lama atau file baru ("new:N" di image_order = gallery_images[N]).
     * Path yang bukan milik produk ini diabaikan; file baru tanpa urutan ditaruh paling belakang.
     *
     * @return list<string|UploadedFile>
     */
    public function orderedImages(): array
    {
        $product = $this->route('product');
        $savedPaths = $product instanceof Product ? $product->images ?? [] : [];
        $uploads = array_filter((array) $this->file('gallery_images', []), fn (mixed $file): bool => $file instanceof UploadedFile);
        $order = $this->has('image_order') ? array_unique(array_filter((array) $this->input('image_order'), is_string(...))) : $savedPaths;
        $images = [];

        foreach ($order as $token) {
            if (in_array($token, $savedPaths, true)) {
                $images[] = $token;

                continue;
            }

            $index = str_starts_with($token, 'new:') ? substr($token, 4) : null;

            if ($index !== null && isset($uploads[$index])) {
                $images[] = $uploads[$index];
                unset($uploads[$index]);
            }
        }

        return [...$images, ...array_values($uploads)];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'product_category_id' => 'kategori',
            'name' => 'nama produk',
            'short_description' => 'deskripsi singkat',
            'badge' => 'badge',
            'price' => 'harga normal',
            'discount_type' => 'jenis diskon',
            'discount_value' => 'nilai diskon',
            'duration_days' => 'durasi',
            'benefits' => 'benefit',
            'benefits.*' => 'benefit',
            'delivery_commands' => 'command pengiriman',
            'delivery_commands.*' => 'command pengiriman',
            'duration_prices.*.price' => 'harga',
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
            'type_attributes.balance_per_thousand' => 'Balance per Rp1.000',
            'type_attributes.min_price' => 'nominal minimal',
            'type_attributes.max_price' => 'nominal maksimal',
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
            'gallery_images' => 'gambar produk',
            'gallery_images.*' => 'gambar produk',
            'type_attributes.tag_text' => 'teks tag',
            'type_attributes.items' => 'isi paket',
            'available_from' => 'mulai dijual',
            'available_until' => 'selesai dijual',
            'purchase_limit' => 'batas beli',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'product_category_id.exists' => 'Pilih kategori yang ada di server ini.',
            'price.min' => 'Harga minimal '.Rupiah::format(Order::MINIMUM_PAYMENT).'.',
            'price.max' => 'Harga maksimal '.Rupiah::format(Order::MAXIMUM_PAYMENT).' (batas QRIS per transaksi).',
            'duration_prices.*.price.min' => 'Harga minimal '.Rupiah::format(Order::MINIMUM_PAYMENT).'.',
            'duration_prices.*.price.max' => 'Harga maksimal '.Rupiah::format(Order::MAXIMUM_PAYMENT).' (batas QRIS per transaksi).',
            'discount_value.required_with' => 'Isi nilai diskonnya.',
            'discount_value.lt' => 'Potongan harus lebih kecil dari harga normal.',
            'discount_value.max' => 'Diskon persen maksimal 99%.',
            'delivery_commands.required_if' => 'Isi minimal satu command supaya produk otomatis terkirim ke pemain.',
            'duration_prices.*.discount_value.required_with' => 'Isi nilai diskonnya.',
            'duration_prices.*.discount_value.max' => 'Diskon persen maksimal 99%.',
            'custom_fields.*.label.distinct' => 'Nama isian tidak boleh sama.',
            'type_attributes.color.regex' => 'Warna harus format hex, mis. #f8d045.',
            'type_attributes.items.required' => 'Pilih isi paketnya.',
            'type_attributes.items.min' => 'Paket minimal berisi 2 produk.',
            'type_attributes.items.max' => 'Paket maksimal berisi '.self::MAX_BUNDLE_ITEMS.' produk.',
            'type_attributes.items.*.product_id.distinct' => 'Ada produk yang dipilih dua kali.',
            'type_attributes.max_price.gte' => 'Nominal maksimal tidak boleh lebih kecil dari minimal.',
            'available_until.after' => 'Waktu selesai harus setelah waktu mulai.',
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
     * Textarea "satu per baris" diubah jadi array; slug dibuat otomatis dari nama; angka opsional kosong jadi null.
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

        if ($this->selectedDisplayType() === ProductDisplayType::Currency) {
            $typeAttributes['custom_amount'] = filter_var($typeAttributes['custom_amount'] ?? false, FILTER_VALIDATE_BOOLEAN);
        }

        if ($this->isBundle()) {
            $typeAttributes['items'] = $this->bundleItemRows($typeAttributes['items'] ?? []);
            $typeAttributes['credits_owned_rank'] = filter_var($typeAttributes['credits_owned_rank'] ?? false, FILTER_VALIDATE_BOOLEAN);
        }

        $this->merge([
            'slug' => $this->automaticSlug(),
            'benefits' => $this->splitLines($this->input('benefits')),
            'delivery_commands' => $this->splitLines($this->input('delivery_commands')),
            'discount_type' => $this->filled('discount_type') ? $this->input('discount_type') : null,
            'discount_value' => $this->filled('discount_type') && $this->filled('discount_value') ? $this->input('discount_value') : null,
            'duration_days' => $this->filled('duration_days') ? $this->input('duration_days') : null,
            'badge' => $this->filled('badge') ? trim((string) $this->input('badge')) : null,
            'is_active' => $this->boolean('is_active'),
            'is_featured' => $this->boolean('is_featured'),
            'requires_online' => $this->boolean('requires_online'),
            'custom_fields' => $this->customFieldRows(),
            'type_attributes' => $typeAttributes,
            /** Custom balance: harga produk = nominal minimal (untuk label "Mulai" di kartu), tanpa diskon. */
            ...($typeAttributes['custom_amount'] ?? false ? [
                'price' => $typeAttributes['min_price'] ?? null,
                'discount_type' => null,
                'discount_value' => null,
            ] : []),
            'duration_prices' => $this->durationPriceRows(),
            'available_from' => $this->filled('available_from') ? $this->input('available_from') : null,
            'available_until' => $this->filled('available_until') ? $this->input('available_until') : null,
            'purchase_limit' => $this->filled('purchase_limit') ? $this->input('purchase_limit') : null,
            ...($this->isBundle() ? ['fulfillment_mode' => FulfillmentMode::Automatic->value] : []),
        ]);
    }

    /**
     * Baris isi paket dari form: "id-produk:pilihan" (mis. "12:permanen"). Baris kosong dibuang.
     *
     * @return list<array{product_id: int, option: string}>
     */
    private function bundleItemRows(mixed $rows): array
    {
        $items = [];

        foreach ((array) $rows as $row) {
            if (is_array($row)) {
                $items[] = ['product_id' => (int) ($row['product_id'] ?? 0), 'option' => (string) ($row['option'] ?? '')];

                continue;
            }

            [$productId, $option] = array_pad(explode(':', (string) $row, 2), 2, '');

            if ($productId !== '') {
                $items[] = ['product_id' => (int) $productId, 'option' => $option];
            }
        }

        return $items;
    }

    /**
     * Baris harga per durasi: isian kosong jadi null, command "satu per baris" jadi array.
     * Jenis diskon dari form bernama "discount_type_{id kategori}" (lihat admin/products/duration-prices.blade.php).
     *
     * @return array<string, array{price: mixed, discount_type: mixed, discount_value: mixed, delivery_commands: list<string>}>
     */
    private function durationPriceRows(): array
    {
        $rows = [];

        foreach ((array) $this->input('duration_prices', []) as $key => $row) {
            $row = (array) $row;
            $discountType = $row['discount_type_'.$this->integer('product_category_id')] ?? $row['discount_type'] ?? null;
            $hasDiscountType = filled($discountType);

            $rows[(string) $key] = [
                'price' => filled($row['price'] ?? null) ? $row['price'] : null,
                'discount_type' => $hasDiscountType ? $discountType : null,
                'discount_value' => $hasDiscountType && filled($row['discount_value'] ?? null) ? $row['discount_value'] : null,
                'delivery_commands' => $this->splitLines($row['delivery_commands'] ?? null),
            ];
        }

        return $rows;
    }

    /**
     * Harga setelah diskon tidak boleh di bawah nominal QRIS terkecil.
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
                if (count($this->orderedImages()) > self::MAX_IMAGES) {
                    $validator->errors()->add('gallery_images', 'Maksimal '.self::MAX_IMAGES.' gambar per produk.');
                }
            },
            function (Validator $validator): void {
                if ($this->isBundle() && ! $validator->errors()->has('type_attributes*')) {
                    $this->validateBundleItems($validator);
                }
            },
            function (Validator $validator): void {
                if ($this->usesDurationOptions()) {
                    $this->validateDurationPrices($validator);

                    return;
                }

                $discountType = DiscountType::tryFrom((string) $this->input('discount_type'));

                if ($validator->errors()->hasAny(['price', 'discount_value']) || $discountType === null) {
                    return;
                }

                $price = $this->integer('price');

                if ($price - $discountType->discountAmount($price, $this->integer('discount_value')) < Order::MINIMUM_PAYMENT) {
                    $validator->errors()->add('discount_value', 'Harga setelah diskon minimal '.Rupiah::format(Order::MINIMUM_PAYMENT).'.');
                }
            },
        ];
    }

    /**
     * Minimal satu durasi diberi harga; diskon tidak boleh menghabiskan harga; produk otomatis wajib punya command
     * di setiap durasi yang dijual.
     */
    /**
     * Isi paket: produk otomatis di server ini (bukan paket lain, bukan custom), pilihannya masih dijual dan punya command.
     * Rank wajib pilihan Permanen, dan satu paket maksimal berisi satu rank.
     */
    private function validateBundleItems(Validator $validator): void
    {
        $rows = (array) $this->input('type_attributes.items', []);
        $products = Product::query()
            ->with('category')
            ->whereKey(array_column($rows, 'product_id'))
            ->whereHas('category', fn ($query) => $query->where('server_id', $this->currentServer()->id))
            ->get()
            ->keyBy('id');
        $rankCount = 0;

        foreach ($rows as $index => $row) {
            $field = "type_attributes.items.{$index}.product_id";
            $product = $products->get($row['product_id']);
            $option = $product?->findPurchaseOption($row['option']);

            $problem = match (true) {
                $product === null => 'Produk ini tidak ditemukan di server ini.',
                $product->isBundle() => "{$product->name} adalah paket. Paket tidak bisa berisi paket lain.",
                $product->isCustom() => "{$product->name} adalah produk custom. Paket hanya boleh berisi produk otomatis.",
                $product->isCustomBalance() => "{$product->name} nominalnya diketik pemain, jadi tidak bisa masuk paket.",
                $option === null => "Pilihan {$product->name} ini sudah tidak dijual. Pilih lagi.",
                array_filter($option->deliveryCommands, fn (string $command): bool => trim($command) !== '') === [] => "{$product->name} belum punya command pengiriman.",
                $product->category->display_type === ProductDisplayType::Rank && $option->durationDays !== null => "Rank di dalam paket harus pilihan Permanen ({$product->name}).",
                default => null,
            };

            if ($problem !== null) {
                $validator->errors()->add($field, $problem);

                continue;
            }

            if ($product->category->display_type === ProductDisplayType::Rank && ++$rankCount > 1) {
                $validator->errors()->add($field, 'Satu paket maksimal berisi satu rank.');
            }
        }
    }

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

            if ($validator->errors()->hasAny(["{$prefix}.price", "{$prefix}.discount_value"])) {
                $hasPricedOption = true;

                continue;
            }

            $price = (int) $this->input("{$prefix}.price");

            if ($price < 1) {
                continue;
            }

            $hasPricedOption = true;
            $discountType = DiscountType::tryFrom((string) $this->input("{$prefix}.discount_type"));

            if ($discountType !== null && $price - $discountType->discountAmount($price, (int) $this->input("{$prefix}.discount_value")) < Order::MINIMUM_PAYMENT) {
                $validator->errors()->add("{$prefix}.discount_value", 'Harga setelah diskon minimal '.Rupiah::format(Order::MINIMUM_PAYMENT).'.');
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
     * Slug dari nama produk, unik di kategorinya (nama kembar jadi "lunaris-2", "lunaris-3", ...).
     * Produk yang diubah tanpa ganti nama & kategori tetap memakai slug lamanya, supaya link yang sudah dibagikan tidak putus.
     */
    private function automaticSlug(): string
    {
        /** @var Product|null $product */
        $product = $this->route('product');
        $categoryId = $this->integer('product_category_id');

        if ($product !== null && $product->name === trim((string) $this->input('name')) && $product->product_category_id === $categoryId) {
            return $product->slug;
        }

        $baseSlug = Str::limit(Str::slug((string) $this->input('name')), 60, '') ?: 'produk';
        $takenSlugs = Product::query()
            ->where('product_category_id', $categoryId)
            ->when($product !== null, fn ($query) => $query->whereKeyNot($product->id))
            ->where(fn ($query) => $query->where('slug', $baseSlug)->orWhere('slug', 'like', $baseSlug.'-%'))
            ->pluck('slug')
            ->all();

        $slug = $baseSlug;
        for ($suffix = 2; in_array($slug, $takenSlugs, true); $suffix++) {
            $slug = "{$baseSlug}-{$suffix}";
        }

        return $slug;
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
