{{--
    Cara pengiriman produk: Otomatis (command server) atau Custom (form isian + kode pesanan ke WhatsApp admin).
    @var \App\Models\Product $product
    @var \Closure(mixed): string $lines
    @var bool $isBundle  paket selalu otomatis; command di sini jadi command tambahan setelah isi paket
--}}
@php
    use App\CustomFieldType;
    use App\FulfillmentMode;

    $isBundle ??= false;
    $selectedMode = $isBundle ? FulfillmentMode::Automatic->value : old('fulfillment_mode', $product->fulfillment_mode?->value ?? FulfillmentMode::Automatic->value);
    $customFields = array_values(old('custom_fields', $product->custom_fields ?? []));
    $fieldTypes = CustomFieldType::cases();
@endphp

<section class="card p-5 sm:p-6" data-fulfillment>
    <h2 class="font-display text-xl text-white">Pengiriman</h2>
    <p class="mt-1 text-sm text-iron-400">Bagaimana produk sampai ke pemain setelah dibayar dengan Coin.</p>

    <div class="mt-4 grid gap-3 sm:grid-cols-2" data-hide-for-type="bundle" @if ($isBundle) hidden @endif>
        @foreach (FulfillmentMode::cases() as $mode)
            <label class="group relative flex cursor-pointer gap-3 rounded-xl border-2 border-white/10 bg-ink-950/50 p-4 transition hover:border-white/25 has-checked:border-gold-400 has-checked:bg-gold-400/10 has-focus-visible:ring-2 has-focus-visible:ring-gold-300">
                <input type="radio" name="fulfillment_mode" value="{{ $mode->value }}" class="sr-only" data-fulfillment-mode @checked($selectedMode === $mode->value)>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-bold text-white">{{ $mode->label() }}</span>
                    <span class="mt-0.5 block text-xs text-iron-400">{{ $mode->description() }}</span>
                </span>
                <x-icon name="check" class="hidden size-5 shrink-0 text-gold-300 group-has-checked:block" />
            </label>
        @endforeach
    </div>
    @error('fulfillment_mode') <p class="admin-error">{{ $message }}</p> @enderror

    {{-- Otomatis: command server --}}
    <fieldset class="mt-5" data-fulfillment-panel="{{ FulfillmentMode::Automatic->value }}"
        @if ($selectedMode !== FulfillmentMode::Automatic->value) hidden disabled @endif>
        <fieldset class="min-w-0" data-pricing-single @if ($usesDurations ?? false) hidden disabled @endif>
            <label for="delivery_commands" class="admin-label">
                <span data-hide-for-type="bundle" @if ($isBundle) hidden @endif>Command pengiriman</span>
                <span data-show-for-type="bundle" @unless ($isBundle) hidden @endunless>Command tambahan <span class="font-normal normal-case tracking-normal text-iron-500">(opsional, setelah command isi paket)</span></span>
            </label>
            <textarea id="delivery_commands" name="delivery_commands" rows="3" class="admin-input font-mono" placeholder="lp user {player} parent set lunaris"
                @error('delivery_commands*') aria-invalid="true" @enderror>{{ $lines(old('delivery_commands', $product->delivery_commands ?? [])) }}</textarea>
            @error('delivery_commands*')
                <p class="admin-error">{{ $message }}</p>
            @else
                <p class="admin-hint">Dijalankan console server, satu per baris tanpa <code class="text-iron-300">/</code>. <code class="text-iron-300">{player}</code> diganti nickname pembeli, <code class="text-iron-300">{uuid}</code> dengan UUID-nya.</p>
            @enderror
        </fieldset>
        <p class="admin-hint" data-pricing-durations-note @unless ($usesDurations ?? false) hidden @endunless>
            Command diisi per durasi di bagian <span class="text-iron-200">Harga per durasi</span>.
        </p>

        <label class="mt-4 flex cursor-pointer items-center justify-between gap-4 rounded-lg bg-white/5 px-4 py-3">
            <span>
                <span class="block text-sm font-semibold text-white">Pemain harus online saat dikirim</span>
                <span class="block text-xs text-iron-400">Nyalakan untuk command yang memberi item ke inventory. Rank dan saldo tidak perlu.</span>
            </span>
            <input type="checkbox" name="requires_online" value="1" class="peer sr-only" @checked(old('requires_online', $product->requires_online))>
            <span class="relative h-6 w-11 shrink-0 rounded-full bg-ink-700 transition peer-checked:bg-emerald-500 peer-focus-visible:ring-2 peer-focus-visible:ring-gold-300 after:absolute after:top-0.5 after:left-0.5 after:size-5 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-5"></span>
        </label>
    </fieldset>

    {{-- Custom: isian form untuk pemain --}}
    <fieldset class="mt-5" data-fulfillment-panel="{{ FulfillmentMode::Manual->value }}"
        @if ($selectedMode !== FulfillmentMode::Manual->value) hidden disabled @endif>
        <legend class="admin-label">Isian form untuk pemain</legend>
        <p class="admin-hint">Diisi pemain sebelum membayar, lalu ikut terkirim di pesan WhatsApp ke admin. Harga tetap sama apa pun isiannya.</p>

        <div class="mt-3 space-y-3" data-custom-field-list>
            @foreach ($customFields as $index => $field)
                @include('admin.products.custom-field-row', ['index' => $index, 'field' => $field, 'fieldTypes' => $fieldTypes])
            @endforeach
        </div>

        <template data-custom-field-template>
            @include('admin.products.custom-field-row', ['index' => '__INDEX__', 'field' => ['type' => CustomFieldType::Text->value, 'required' => true], 'fieldTypes' => $fieldTypes])
        </template>

        <button type="button" class="mt-3 inline-flex items-center gap-2 rounded-lg border border-dashed border-white/20 px-3 py-2 text-sm font-semibold text-iron-200 transition hover:border-gold-400 hover:text-gold-200"
            data-custom-field-add data-next-index="{{ count($customFields) }}">
            <x-icon name="plus" /> Tambah isian
        </button>
        @error('custom_fields') <p class="admin-error">{{ $message }}</p> @enderror
    </fieldset>
</section>
