<?php

namespace App\Http\Requests\Admin;

use App\Models\CoinPackage;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CoinPackageRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:60'],
            'coin_amount' => ['required', 'integer', 'min:1', 'max:10000000'],
            'price' => ['required', 'integer', 'min:'.CoinPackage::MIN_PRICE, 'max:'.CoinPackage::MAX_PRICE],
            'badge' => ['nullable', 'string', 'max:30'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * Harga boleh diketik dengan titik ribuan (10.000).
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'price' => is_string($this->input('price')) ? str_replace(['.', ' ', 'Rp', 'rp'], '', $this->input('price')) : $this->input('price'),
            'coin_amount' => is_string($this->input('coin_amount')) ? str_replace(['.', ' '], '', $this->input('coin_amount')) : $this->input('coin_amount'),
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama paket',
            'coin_amount' => 'jumlah Coin',
            'price' => 'harga',
            'sort_order' => 'urutan',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'price.min' => 'Harga minimal '.CoinPackage::formatRupiah(CoinPackage::MIN_PRICE).'.',
            'price.max' => 'Harga maksimal '.CoinPackage::formatRupiah(CoinPackage::MAX_PRICE).' (batas QRIS per transaksi).',
        ];
    }
}
