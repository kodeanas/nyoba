<?php

namespace App\Models;

use App\BundleItem;
use App\CustomFieldType;
use App\DiscountType;
use App\FulfillmentMode;
use App\ProductDisplayType;
use App\ProductOption;
use App\Rupiah;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Produk store, harga dalam Rupiah. price = harga normal; harga bayar = harga normal dikurangi diskon (fixed/persen).
 * type_attributes berisi kolom khusus sesuai tipe kategorinya.
 */
#[Fillable([
    'product_category_id', 'name', 'slug', 'price', 'discount_type', 'discount_value', 'badge', 'duration_days', 'duration_prices', 'fulfillment_mode',
    'short_description', 'benefits', 'delivery_commands', 'requires_online', 'custom_fields', 'type_attributes', 'images', 'sort_order', 'is_active', 'is_featured',
    'available_from', 'available_until', 'purchase_limit',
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
            'price' => 'integer',
            'discount_type' => DiscountType::class,
            'discount_value' => 'integer',
            'duration_days' => 'integer',
            'duration_prices' => 'array',
            'benefits' => 'array',
            'delivery_commands' => 'array',
            'requires_online' => 'boolean',
            'fulfillment_mode' => FulfillmentMode::class,
            'custom_fields' => 'array',
            'type_attributes' => 'array',
            'images' => 'array',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
            'available_from' => 'datetime',
            'available_until' => 'datetime',
            'purchase_limit' => 'integer',
        ];
    }

    /** Folder upload gambar produk di disk "public". */
    public const IMAGE_DIRECTORY = 'products';

    /**
     * URL gambar berperan khusus di type_attributes (ikon/prefix rank).
     */
    public function typeImageUrl(string $key): ?string
    {
        $path = $this->type_attributes[$key] ?? null;

        if (! is_string($path) || $path === '') {
            return null;
        }

        return self::imagePathUrl($path);
    }

    /**
     * Semua gambar produk, sesuai urutan yang diatur admin.
     *
     * @return list<string>
     */
    public function imageUrls(): array
    {
        return array_map(self::imagePathUrl(...), $this->images ?? []);
    }

    /**
     * Gambar utama di list: ikon rank bila ada, selain itu gambar produk pertama.
     */
    public function coverImageUrl(): ?string
    {
        return $this->typeImageUrl('icon_path') ?? $this->imageUrls()[0] ?? null;
    }

    /**
     * Path "images/..." = aset bawaan di folder public; selain itu = hasil upload di disk public.
     */
    public static function imagePathUrl(string $path): string
    {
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
     * Alamat halaman detail produk di store publik server pemilik produk.
     */
    public function storeUrl(): string
    {
        $currentServer = Server::current();
        $server = $currentServer?->id === $this->category->server_id ? $currentServer : $this->category->server;

        return route('server.store.product', ['server' => $server, 'categorySlug' => $this->category->slug, 'productSlug' => $this->slug]);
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

    /**
     * Pilihan beli produk. Kategori berpilihan durasi: satu pilihan per durasi yang sudah diberi harga.
     * Selain itu (atau bila belum ada durasi yang diberi harga): satu pilihan dari kolom harga produk.
     *
     * @return non-empty-list<ProductOption>
     */
    public function purchaseOptions(): array
    {
        $options = [];
        /** Paket selalu satu harga, walau kategorinya diberi pilihan durasi. */
        $durationOptions = $this->isBundle() ? [] : ($this->category?->durationOptionDays() ?? []);

        foreach ($durationOptions as $durationDays) {
            $price = $this->duration_prices[ProductOption::keyFor($durationDays)] ?? null;

            if (! is_array($price) || (int) ($price['price'] ?? 0) < 1) {
                continue;
            }

            $options[] = new ProductOption(
                key: ProductOption::keyFor($durationDays),
                durationDays: $durationDays,
                price: (int) $price['price'],
                discountType: DiscountType::tryFrom((string) ($price['discount_type'] ?? '')),
                discountValue: isset($price['discount_value']) ? (int) $price['discount_value'] : null,
                deliveryCommands: array_values(array_map('strval', (array) ($price['delivery_commands'] ?? []))),
                isDurationOption: true,
            );
        }

        return $options !== [] ? $options : [new ProductOption(
            key: ProductOption::DEFAULT_KEY,
            durationDays: $this->duration_days,
            price: (int) $this->price,
            discountType: $this->discount_type,
            discountValue: $this->discount_value,
            deliveryCommands: $this->withBalanceAmount($this->delivery_commands ?? [], (int) ($this->type_attributes['amount'] ?? 0)),
            isDurationOption: false,
        )];
    }

    /**
     * Produk Balance dengan nominal bebas: pemain mengetik nominal Rupiah, Balance dihitung dari kurs.
     */
    public function isCustomBalance(): bool
    {
        return $this->category?->display_type === ProductDisplayType::Currency && (bool) ($this->type_attributes['custom_amount'] ?? false);
    }

    /** Kurs custom balance: Balance yang didapat per Rp1.000. */
    public function balancePerThousand(): int
    {
        return (int) ($this->type_attributes['balance_per_thousand'] ?? 0);
    }

    public function customBalanceMinPrice(): int
    {
        return max((int) ($this->type_attributes['min_price'] ?? 0), Order::MINIMUM_PAYMENT);
    }

    public function customBalanceMaxPrice(): int
    {
        return min((int) ($this->type_attributes['max_price'] ?? Order::MAXIMUM_PAYMENT), Order::MAXIMUM_PAYMENT);
    }

    /**
     * Balance untuk nominal Rupiah tertentu, dibulatkan ke bawah.
     */
    public function balanceForPrice(int $price): int
    {
        return intdiv($price * $this->balancePerThousand(), 1000);
    }

    /**
     * Pilihan beli custom balance untuk nominal yang diketik pemain. {amount} di command diganti jumlah Balance-nya.
     */
    public function customBalanceOption(int $price): ProductOption
    {
        $amount = $this->balanceForPrice($price);

        return new ProductOption(
            key: ProductOption::DEFAULT_KEY,
            durationDays: null,
            price: $price,
            discountType: null,
            discountValue: null,
            deliveryCommands: $this->withBalanceAmount($this->delivery_commands ?? [], $amount),
            isDurationOption: false,
            customLabel: '$'.number_format($amount, 0, ',', '.'),
        );
    }

    /**
     * Produk Balance: {amount} di command diganti jumlah Balance. Produk lain / jumlah belum ada: command apa adanya.
     *
     * @param  array<int, string>  $commands
     * @return list<string>
     */
    private function withBalanceAmount(array $commands, int $amount): array
    {
        $commands = array_values(array_map('strval', $commands));

        if ($amount < 1 || $this->category?->display_type !== ProductDisplayType::Currency) {
            return $commands;
        }

        return array_map(fn (string $command): string => str_replace('{amount}', (string) $amount, $command), $commands);
    }

    public function findPurchaseOption(?string $key): ?ProductOption
    {
        return collect($this->purchaseOptions())->first(fn (ProductOption $option): bool => $option->key === $key);
    }

    /**
     * Pilihan termurah, untuk harga "mulai dari" di kartu produk.
     */
    public function cheapestOption(): ProductOption
    {
        return collect($this->purchaseOptions())->sortBy(fn (ProductOption $option): int => $option->finalPrice())->first();
    }

    public function hasDurationOptions(): bool
    {
        return $this->purchaseOptions()[0]->isDurationOption;
    }

    /**
     * Tingkat rank (urutan upgrade). 0 bila bukan rank / belum diisi.
     */
    public function rankTier(): int
    {
        return (int) ($this->type_attributes['tier'] ?? 0);
    }

    public function isBundle(): bool
    {
        return $this->category?->display_type === ProductDisplayType::Bundle;
    }

    /**
     * Isi paket dari type_attributes.items ([{product_id, option}]). Produk yang disembunyikan tetap dihitung;
     * produk yang sudah tidak ada atau pilihannya sudah tidak dijual dilewati.
     *
     * @return list<BundleItem>
     */
    public function bundleItems(): array
    {
        if (! $this->isBundle()) {
            return [];
        }

        return once(function (): array {
            $rows = array_values(array_filter((array) ($this->type_attributes['items'] ?? []), is_array(...)));
            $products = self::query()->with('category')->whereKey(array_column($rows, 'product_id'))->get()->keyBy('id');
            $items = [];

            foreach ($rows as $row) {
                $product = $products->get((int) ($row['product_id'] ?? 0));
                $option = $product?->findPurchaseOption((string) ($row['option'] ?? ''));

                if ($option !== null) {
                    $items[] = new BundleItem($product, $option);
                }
            }

            return $items;
        });
    }

    /**
     * Paket di server yang sama yang berisi produk ini.
     *
     * @return Collection<int, self>
     */
    public function bundlesContaining(): Collection
    {
        return self::query()
            ->whereHas('category', fn (Builder $query) => $query
                ->where('display_type', ProductDisplayType::Bundle)
                ->where('server_id', $this->category->server_id))
            ->get()
            ->filter(fn (self $bundle): bool => in_array($this->id, array_map(
                fn (mixed $row): int => (int) (is_array($row) ? ($row['product_id'] ?? 0) : 0),
                (array) ($bundle->type_attributes['items'] ?? []),
            ), true))
            ->values();
    }

    /**
     * Rank permanen di dalam paket (maksimal satu).
     */
    public function bundleRankItem(): ?BundleItem
    {
        return collect($this->bundleItems())->first(fn (BundleItem $item): bool => $item->isRank());
    }

    /**
     * Total harga satuan isi paket saat ini.
     */
    public function bundleValue(): int
    {
        return array_sum(array_map(fn (BundleItem $item): int => $item->value(), $this->bundleItems()));
    }

    /**
     * Saklar paket: ON = rank yang sudah dimiliki dipotong dari harga; OFF = paket ditutup bila rank-nya sudah dimiliki.
     */
    public function creditsOwnedRank(): bool
    {
        return (bool) ($this->type_attributes['credits_owned_rank'] ?? false);
    }

    /**
     * Masih dalam jadwal jual (kolom kosong = tidak dibatasi).
     */
    public function isOnSale(?Carbon $now = null): bool
    {
        $now ??= now();

        return ($this->available_from === null || $this->available_from->lte($now))
            && ($this->available_until === null || $this->available_until->gt($now));
    }

    /**
     * Satu baris benefit dengan format sederhana: **tebal**, *miring*, ~~coret~~. HTML mentah dibuang.
     */
    public static function renderBenefit(string $benefit): HtmlString
    {
        return new HtmlString(Str::inlineMarkdown($benefit, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]));
    }

    /**
     * Grup LuckPerms yang dianggap rank ini: grup utama + grup lain yang setara (huruf kecil).
     *
     * @return list<string>
     */
    public function luckPermsGroups(): array
    {
        $groups = [$this->type_attributes['luckperms_group'] ?? null, ...(array) ($this->type_attributes['equivalent_groups'] ?? [])];

        return array_values(array_unique(array_filter(
            array_map(fn (mixed $group): string => is_string($group) ? mb_strtolower(trim($group)) : '', $groups),
            fn (string $group): bool => $group !== '',
        )));
    }

    /**
     * Durasi yang dijual produk ini, mis. "30 hari · 60 hari · Permanen".
     */
    public function purchaseOptionsSummary(): string
    {
        return implode(' · ', array_map(fn (ProductOption $option): string => $option->label(), $this->purchaseOptions()));
    }

    public function hasDiscount(): bool
    {
        return $this->discount_type !== null && $this->discount_value > 0;
    }

    /**
     * Potongan dalam Rupiah (0 bila tanpa diskon).
     *
     * @return Attribute<int, never>
     */
    protected function discountAmount(): Attribute
    {
        return Attribute::get(fn (): int => $this->hasDiscount()
            ? $this->discount_type->discountAmount($this->price, $this->discount_value)
            : 0);
    }

    /**
     * Harga yang dibayar pemain setelah diskon.
     *
     * @return Attribute<int, never>
     */
    protected function finalPrice(): Attribute
    {
        return Attribute::get(fn (): int => $this->price - $this->discount_amount);
    }

    /**
     * Label diskon singkat, mis. "-25%" atau "-Rp5.000".
     *
     * @return Attribute<string|null, never>
     */
    protected function discountLabel(): Attribute
    {
        return Attribute::get(fn (): ?string => match (true) {
            ! $this->hasDiscount() => null,
            $this->discount_type === DiscountType::Percent => "-{$this->discount_value}%",
            default => '-'.Rupiah::format($this->discount_value),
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
     * Masih dalam jadwal jual.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOnSale(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query->whereNull('available_from')->orWhere('available_from', '<=', now()))
            ->where(fn (Builder $query) => $query->whereNull('available_until')->orWhere('available_until', '>', now()));
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }
}
