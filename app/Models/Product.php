<?php

namespace App\Models;

use App\CustomFieldType;
use App\DiscountType;
use App\FulfillmentMode;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Produk store, harga dalam Coin. price_coins = harga normal; harga bayar = harga normal dikurangi diskon (fixed/persen).
 * type_attributes berisi kolom khusus sesuai tipe kategorinya.
 */
#[Fillable([
    'product_category_id', 'name', 'slug', 'price_coins', 'discount_type', 'discount_value', 'badge', 'duration_days', 'fulfillment_mode',
    'short_description', 'benefits', 'delivery_commands', 'requires_online', 'custom_fields', 'type_attributes', 'sort_order', 'is_active',
])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'fulfillment_mode' => 'automatic',
    ];

    /** Tingkat kelangkaan untuk produk tipe Item. */
    public const RARITIES = ['Common', 'Uncommon', 'Rare', 'Epic', 'Legendary'];

    /** Saran label badge di form admin (boleh diisi bebas). */
    public const BADGE_SUGGESTIONS = ['Terlaris', 'Baru', 'Promo', 'Terbatas'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_coins' => 'integer',
            'discount_type' => DiscountType::class,
            'discount_value' => 'integer',
            'duration_days' => 'integer',
            'benefits' => 'array',
            'delivery_commands' => 'array',
            'requires_online' => 'boolean',
            'fulfillment_mode' => FulfillmentMode::class,
            'custom_fields' => 'array',
            'type_attributes' => 'array',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** Folder upload gambar produk di disk "public". */
    public const IMAGE_DIRECTORY = 'products';

    /**
     * URL gambar di type_attributes (ikon/prefix rank, gambar item).
     * Path "images/..." = aset bawaan di folder public; selain itu = hasil upload di disk public.
     */
    public function typeImageUrl(string $key): ?string
    {
        $path = $this->type_attributes[$key] ?? null;

        if (! is_string($path) || $path === '') {
            return null;
        }

        return self::isBundledImage($path) ? asset($path) : asset('storage/'.$path);
    }

    /**
     * Aset bawaan (folder public/images) tidak boleh ikut terhapus saat gambar diganti.
     */
    public static function isBundledImage(string $path): bool
    {
        return str_starts_with($path, 'images/');
    }

    /**
     * Alamat halaman detail produk di store publik.
     */
    public function storeUrl(): string
    {
        return route('evertalemc.store.product', [$this->category->slug, $this->slug]);
    }

    /**
     * Produk custom: dibayar dulu, lalu diproses admin lewat kode pesanan + WhatsApp.
     */
    public function isCustom(): bool
    {
        return $this->fulfillment_mode === FulfillmentMode::Manual;
    }

    /**
     * Isian form produk custom (diatur admin).
     *
     * @return list<array{key: string, label: string, type: CustomFieldType, required: bool, placeholder: string|null}>
     */
    public function customFieldDefinitions(): array
    {
        if (! $this->isCustom()) {
            return [];
        }

        return array_values(array_filter(array_map(fn (array $field): ?array => CustomFieldType::tryFrom($field['type'] ?? '') ? [
            'key' => (string) $field['key'],
            'label' => (string) $field['label'],
            'type' => CustomFieldType::from($field['type']),
            'required' => (bool) ($field['required'] ?? false),
            'placeholder' => $field['placeholder'] ?? null,
        ] : null, $this->custom_fields ?? [])));
    }

    /**
     * Aturan validasi isian pemain saat membeli, mis. custom.teks-tag => required|max:60.
     *
     * @return array<string, list<string>>
     */
    public function customFieldRules(): array
    {
        $rules = [];

        foreach ($this->customFieldDefinitions() as $field) {
            $rules['custom.'.$field['key']] = [$field['required'] ? 'required' : 'nullable', ...$field['type']->valueRules()];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function customFieldAttributeNames(): array
    {
        return collect($this->customFieldDefinitions())
            ->mapWithKeys(fn (array $field): array => ['custom.'.$field['key'] => strtolower($field['label'])])
            ->all();
    }

    /**
     * Isian pemain yang terisi, disalin ke pesanan (label disimpan supaya tetap terbaca walau form diubah admin).
     *
     * @param  array<string, mixed>  $values
     * @return list<array{label: string, type: string, value: string}>
     */
    public function customInputsFrom(array $values): array
    {
        $inputs = [];

        foreach ($this->customFieldDefinitions() as $field) {
            $value = trim((string) ($values[$field['key']] ?? ''));

            if ($value !== '') {
                $inputs[] = ['label' => $field['label'], 'type' => $field['type']->value, 'value' => $value];
            }
        }

        return $inputs;
    }

    public function hasDiscount(): bool
    {
        return $this->discount_type !== null && $this->discount_value > 0;
    }

    /**
     * Potongan dalam Coin (0 bila tanpa diskon).
     *
     * @return Attribute<int, never>
     */
    protected function discountCoins(): Attribute
    {
        return Attribute::get(fn (): int => $this->hasDiscount()
            ? $this->discount_type->discountCoins($this->price_coins, $this->discount_value)
            : 0);
    }

    /**
     * Harga yang dibayar pemain setelah diskon.
     *
     * @return Attribute<int, never>
     */
    protected function finalPriceCoins(): Attribute
    {
        return Attribute::get(fn (): int => $this->price_coins - $this->discount_coins);
    }

    /**
     * Label diskon singkat, mis. "-25%" atau "-50 Coin".
     *
     * @return Attribute<string|null, never>
     */
    protected function discountLabel(): Attribute
    {
        return Attribute::get(fn (): ?string => match (true) {
            ! $this->hasDiscount() => null,
            $this->discount_type === DiscountType::Percent => "-{$this->discount_value}%",
            default => '-'.number_format($this->discount_value, 0, ',', '.').' Coin',
        });
    }

    /**
     * @return BelongsTo<ProductCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id');
    }

    /**
     * Produk yang tampil di store.
     *
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }
}
