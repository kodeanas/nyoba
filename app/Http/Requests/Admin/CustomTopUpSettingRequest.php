<?php

namespace App\Http\Requests\Admin;

use App\CustomCoinTopUp;
use App\Models\CoinPackage;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Pengaturan top up Coin jumlah custom. Batas dalam Rupiah; kosong = bawaan (min Rp5.000, maks Rp10.000.000).
 */
class CustomTopUpSettingRequest extends FormRequest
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
            'enabled' => ['boolean'],
            'min_price' => ['nullable', 'integer', 'min:'.CustomCoinTopUp::PRICE_PER_COIN, 'max:'.CoinPackage::MAX_PRICE],
            'max_price' => ['nullable', 'integer', 'min:'.CustomCoinTopUp::PRICE_PER_COIN, 'max:'.CoinPackage::MAX_PRICE],
        ];
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if ($this->minPrice() > $this->maxPrice()) {
                    $validator->errors()->add('max_price', 'Batas maksimal harus lebih besar dari batas minimal.');
                }
            },
        ];
    }

    public function minPrice(): int
    {
        return (int) ($this->validated('min_price') ?? CustomCoinTopUp::DEFAULT_MIN_PRICE);
    }

    public function maxPrice(): int
    {
        return (int) ($this->validated('max_price') ?? CustomCoinTopUp::DEFAULT_MAX_PRICE);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'min_price.min' => 'Minimal '.CoinPackage::formatRupiah(CustomCoinTopUp::PRICE_PER_COIN).' (harga 1 Coin).',
            'max_price.min' => 'Minimal '.CoinPackage::formatRupiah(CustomCoinTopUp::PRICE_PER_COIN).' (harga 1 Coin).',
            'min_price.max' => 'Maksimal '.CoinPackage::formatRupiah(CoinPackage::MAX_PRICE).' (batas QRIS per transaksi).',
            'max_price.max' => 'Maksimal '.CoinPackage::formatRupiah(CoinPackage::MAX_PRICE).' (batas QRIS per transaksi).',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['min_price' => 'batas minimal', 'max_price' => 'batas maksimal'];
    }

    /**
     * "Rp 5.000" / "5.000" diterima; isian kosong = pakai bawaan.
     */
    protected function prepareForValidation(): void
    {
        $toNumber = fn (mixed $value): mixed => is_string($value) ? str_replace(['.', ' ', 'Rp', 'rp'], '', $value) : $value;

        $this->merge([
            'enabled' => $this->boolean('enabled'),
            'min_price' => filled($this->input('min_price')) ? $toNumber($this->input('min_price')) : null,
            'max_price' => filled($this->input('max_price')) ? $toNumber($this->input('max_price')) : null,
        ]);
    }
}
