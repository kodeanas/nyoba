<?php

namespace App\Http\Requests\Admin;

use App\Models\RuleSection;
use App\RuleSectionType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RuleSectionRequest extends FormRequest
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
        $isRuleList = $this->input('type') === RuleSectionType::Rules->value;

        return [
            'title' => ['required', 'string', 'max:80'],
            'type' => ['required', Rule::enum(RuleSectionType::class)],
            'rules' => $isRuleList ? ['required', 'array', 'min:1', 'max:'.RuleSection::MAX_RULES] : ['nullable', 'array'],
            'rules.*.text' => $isRuleList ? ['required', 'string', 'max:500'] : ['nullable'],
            'rules.*.punishment' => $isRuleList ? ['nullable', 'string', 'max:80'] : ['nullable'],
            'body' => $isRuleList ? ['nullable', 'string'] : ['required', 'string', 'max:5000'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * Baris aturan yang kosong total diabaikan, lalu diurutkan ulang supaya nomornya rapat.
     */
    protected function prepareForValidation(): void
    {
        $rules = is_array($this->input('rules')) ? $this->input('rules') : [];

        $rules = array_values(array_filter(array_map(fn (mixed $rule): ?array => is_array($rule) ? [
            'text' => trim((string) ($rule['text'] ?? '')),
            'punishment' => trim((string) ($rule['punishment'] ?? '')),
        ] : null, $rules), fn (?array $rule): bool => $rule !== null && ($rule['text'] !== '' || $rule['punishment'] !== '')));

        $this->merge([
            'rules' => $rules,
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /**
     * Data siap simpan: bagian daftar aturan tidak menyimpan body, bagian teks tidak menyimpan aturan.
     *
     * @return array<string, mixed>
     */
    public function sectionAttributes(): array
    {
        $attributes = $this->safe()->only(['title', 'type', 'sort_order', 'is_active']);

        if ($attributes['type'] === RuleSectionType::Rules->value) {
            $attributes['rules'] = array_map(fn (array $rule): array => [
                'text' => $rule['text'],
                'punishment' => $rule['punishment'] === '' ? null : $rule['punishment'],
            ], $this->validated('rules'));
            $attributes['body'] = null;
        } else {
            $attributes['rules'] = null;
            $attributes['body'] = $this->validated('body');
        }

        return $attributes;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => 'judul bagian',
            'type' => 'jenis bagian',
            'rules' => 'daftar aturan',
            'rules.*.text' => 'isi aturan',
            'rules.*.punishment' => 'sanksi',
            'body' => 'isi teks',
            'sort_order' => 'urutan',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rules.required' => 'Tulis minimal satu aturan.',
            'rules.*.text.required' => 'Isi aturan wajib diisi (sanksinya boleh kosong).',
        ];
    }
}
