<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class VoteSiteRequest extends FormRequest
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
            'vote_url' => ['required', 'string', 'max:500', 'regex:#^https?://[a-z0-9-]+(\.[a-z0-9-]+)+(/\S*)?$#i'],
            'description' => ['nullable', 'string', 'max:160'],
            'cooldown_hours' => ['required', 'integer', 'min:1', 'max:720'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['boolean'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp,gif', 'max:1024'],
            'remove_logo' => ['boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'vote_url' => is_string($this->input('vote_url')) ? trim($this->input('vote_url')) : $this->input('vote_url'),
            'is_active' => $this->boolean('is_active'),
            'remove_logo' => $this->boolean('remove_logo'),
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama situs',
            'vote_url' => 'link vote',
            'description' => 'keterangan',
            'cooldown_hours' => 'jeda vote',
            'sort_order' => 'urutan',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'vote_url.regex' => 'Link vote harus lengkap, diawali https://',
        ];
    }
}
