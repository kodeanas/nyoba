<?php

namespace App\Http\Requests\Admin;

use App\Models\NewsPost;
use App\NewsTag;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class NewsPostRequest extends FormRequest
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
        /** @var NewsPost|null $newsPost */
        $newsPost = $this->route('newsPost');

        return [
            'title' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:140', 'alpha_dash:ascii', Rule::unique(NewsPost::class)->ignore($newsPost?->id)],
            'tag' => ['required', Rule::enum(NewsTag::class)],
            'body' => ['required', 'string', 'max:20000'],
            'author_name' => ['required', 'string', 'regex:/^[A-Za-z0-9_]{3,16}$/'],
            'cover' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp,gif', 'max:2048'],
            'remove_cover' => ['boolean'],
            'status' => ['required', Rule::in(['draft', 'publish'])],
            'published_at' => ['nullable', 'date'],
            'is_pinned' => ['boolean'],
            'comments_enabled' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => 'judul',
            'slug' => 'slug URL',
            'tag' => 'label',
            'body' => 'isi berita',
            'author_name' => 'penulis',
            'cover' => 'gambar sampul',
            'published_at' => 'waktu terbit',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'slug.unique' => 'Slug ini sudah dipakai berita lain.',
            'author_name.regex' => 'Penulis harus nickname Minecraft (3–16 huruf, angka, atau _).',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'slug' => Str::slug((string) ($this->input('slug') ?: $this->input('title'))),
            'author_name' => trim((string) $this->input('author_name')),
            'remove_cover' => $this->boolean('remove_cover'),
            'is_pinned' => $this->boolean('is_pinned'),
            'comments_enabled' => $this->boolean('comments_enabled'),
        ]);
    }
}
