{{--
    Harga, diskon, dan command per pilihan durasi untuk satu kategori berpilihan durasi.
    Hanya panel kategori terpilih yang tampil & terkirim (lihat [data-product-form] di resources/js/app.js).
    @var \App\Models\Product $product
    @var \App\Models\ProductCategory $durationCategory
    @var bool $isSelected
    @var \Closure(mixed): string $lines
--}}
@php
    use App\DiscountType;
    use App\ProductOption;
@endphp

<fieldset class="card min-w-0 p-5 sm:p-6" data-duration-panel="{{ $durationCategory->id }}" @unless ($isSelected) hidden disabled @endunless>
    <h2 class="font-display text-xl text-white">Harga per durasi</h2>
    <p class="mt-1 text-sm text-iron-400">
        Pilihan durasi diatur di kategori <span class="text-iron-200">{{ $durationCategory->name }}</span>: {{ $durationCategory->durationOptionsSummary() }}.
        Kosongkan harga untuk durasi yang tidak dijual di produk ini.
    </p>
    @error('duration_prices')
        <p class="admin-error">{{ $message }}</p>
    @enderror

    <div class="mt-4 space-y-4">
        @foreach ($durationCategory->durationOptionDays() as $durationDays)
            @php
                $key = ProductOption::keyFor($durationDays);
                $name = "duration_prices[{$key}]";
                $errorPrefix = "duration_prices.{$key}";
                $idPrefix = "duration-{$durationCategory->id}-{$key}";
                $saved = $product->duration_prices[$key] ?? [];
                $price = old("{$errorPrefix}.price", $saved['price'] ?? null);
                /** Radio bernama sama saling mencabut pilihan walau panelnya tersembunyi, jadi namanya dibedakan per kategori. */
                $discountTypeField = "discount_type_{$durationCategory->id}";
                $discountType = (string) old("{$errorPrefix}.{$discountTypeField}", old("{$errorPrefix}.discount_type", $saved['discount_type'] ?? ''));
                $discountValue = old("{$errorPrefix}.discount_value", $saved['discount_value'] ?? null);
                $commands = old("{$errorPrefix}.delivery_commands", $saved['delivery_commands'] ?? []);
                $previewDiscount = DiscountType::tryFrom($discountType)?->discountAmount((int) $price, (int) $discountValue) ?? 0;
            @endphp

            <div class="rounded-xl border border-white/10 bg-ink-950/50 p-4" data-discount>
                <p class="flex items-center gap-2 text-sm font-bold text-white">
                    <x-icon :name="$durationDays === null ? 'crown' : 'clock'" class="size-4 text-gold-300" />
                    {{ ProductOption::labelFor($durationDays) }}
                </p>

                <div class="mt-3 grid gap-4 sm:grid-cols-[9rem_1fr]">
                    <div>
                        <label for="{{ $idPrefix }}-price" class="admin-label">Harga (Rp)</label>
                        <input id="{{ $idPrefix }}-price" name="{{ $name }}[price]" type="number" min="{{ \App\Models\Order::MINIMUM_PAYMENT }}" max="{{ \App\Models\Order::MAXIMUM_PAYMENT }}" value="{{ $price }}"
                            class="admin-input font-mono" placeholder="Tidak dijual" data-discount-price @error("{$errorPrefix}.price") aria-invalid="true" @enderror>
                        @error("{$errorPrefix}.price") <p class="admin-error">{{ $message }}</p> @enderror
                    </div>

                    <fieldset class="min-w-0">
                        <legend class="admin-label">Diskon</legend>
                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            <div class="grid grid-cols-3 gap-1 rounded-lg bg-ink-950 p-1 ring-1 ring-white/10">
                                @foreach (['' => 'Tanpa', DiscountType::Fixed->value => 'Rupiah', DiscountType::Percent->value => 'Persen'] as $typeValue => $typeLabel)
                                    <label class="cursor-pointer rounded-md px-3 py-1.5 text-center text-xs font-semibold text-iron-400 transition hover:text-white has-checked:bg-gold-400 has-checked:text-ink-950 has-focus-visible:ring-2 has-focus-visible:ring-gold-300">
                                        <input type="radio" name="{{ $name }}[{{ $discountTypeField }}]" value="{{ $typeValue }}" class="sr-only" data-discount-type @checked($discountType === $typeValue)>
                                        {{ $typeLabel }}
                                    </label>
                                @endforeach
                            </div>
                            <div class="relative w-32" data-discount-value-field @if ($discountType === '') hidden @endif>
                                <label for="{{ $idPrefix }}-discount" class="sr-only">Nilai diskon {{ ProductOption::labelFor($durationDays) }}</label>
                                <input id="{{ $idPrefix }}-discount" name="{{ $name }}[discount_value]" type="number" min="1" value="{{ $discountValue }}"
                                    class="admin-input mt-0 pr-14 font-mono" placeholder="25" data-discount-value @error("{$errorPrefix}.discount_value") aria-invalid="true" @enderror>
                                <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-xs font-semibold text-iron-400" data-discount-unit>
                                    {{ $discountType === DiscountType::Percent->value ? '%' : 'Rp' }}
                                </span>
                            </div>
                            <span class="ml-auto text-right text-sm">
                                <span class="block text-xs text-red-400 line-through" data-discount-original @unless ($previewDiscount > 0) hidden @endunless>{{ \App\Rupiah::format((int) $price) }}</span>
                                <span class="text-iron-400">Bayar</span>
                                <span class="font-mono font-bold text-white" data-discount-final>{{ \App\Rupiah::format((int) $price - $previewDiscount) }}</span>
                            </span>
                        </div>
                        @error("{$errorPrefix}.discount_value") <p class="admin-error">{{ $message }}</p> @enderror
                    </fieldset>
                </div>

                <div class="mt-4">
                    <label for="{{ $idPrefix }}-commands" class="admin-label">Command pengiriman</label>
                    <textarea id="{{ $idPrefix }}-commands" name="{{ $name }}[delivery_commands]" rows="2" class="admin-input font-mono"
                        placeholder="{{ $durationDays === null ? 'lp user {player} parent set lunaris' : 'lp user {player} parent addtemp lunaris '.$durationDays.'d accumulate' }}"
                        @error("{$errorPrefix}.delivery_commands*") aria-invalid="true" @enderror>{{ $lines($commands) }}</textarea>
                    @error("{$errorPrefix}.delivery_commands*")
                        <p class="admin-error">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        @endforeach
    </div>

    <p class="admin-hint mt-4">
        Command dijalankan console server, satu per baris tanpa <code class="text-iron-300">/</code>. <code class="text-iron-300">{player}</code> diganti nickname pembeli, <code class="text-iron-300">{uuid}</code> dengan UUID-nya.
        Untuk produk Custom, command tidak dipakai.
    </p>
</fieldset>
