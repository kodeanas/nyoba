<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAccessRequest extends FormRequest
{
    /**
     * Edisi Minecraft yang bisa dipilih sebelum masuk store.
     *
     * @var list<string>
     */
    public const EDITIONS = ['java', 'bedrock'];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Java: 3–16 karakter huruf, angka, underscore.
     * Bedrock (gamertag Xbox): 3–16 karakter huruf, angka, spasi, underscore; boleh diawali titik (prefix Floodgate).
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $nicknamePattern = $this->input('edition') === 'bedrock'
            ? '/^\.?[A-Za-z0-9 _]{3,16}$/'
            : '/^[A-Za-z0-9_]{3,16}$/';

        return [
            'edition' => ['required', 'string', Rule::in(self::EDITIONS)],
            'nickname' => ['required', 'string', 'regex:'.$nicknamePattern],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'edition.required' => 'Pilih dulu kamu main di Java atau Bedrock.',
            'edition.in' => 'Pilih Java atau Bedrock.',
            'nickname.required' => 'Nickname Minecraft wajib diisi.',
            'nickname.regex' => $this->input('edition') === 'bedrock'
                ? 'Gamertag Bedrock 3–16 karakter: huruf, angka, spasi, atau underscore (_).'
                : 'Nickname Java 3–16 karakter: huruf, angka, atau underscore (_).',
        ];
    }

    /**
     * Rapikan spasi di awal/akhir nickname sebelum divalidasi.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'nickname' => trim((string) $this->input('nickname')),
        ]);
    }
}
