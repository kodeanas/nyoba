<?php

namespace App\Http\Requests\Admin;

use App\Http\Middleware\ResolveAdminServer;
use App\Models\GalleryMedia;
use App\Models\GalleryPost;
use App\Models\Server;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Postingan gallery dari admin. Foto baru (images[]) dikompres ke WebP; video cukup link YouTube (satu per baris).
 * media[id][sort_order|remove] mengatur urutan / menghapus media yang sudah ada.
 */
class GalleryPostRequest extends FormRequest
{
    /** Ukuran maksimal satu foto (KB) sebelum dikompres. */
    public const MAX_IMAGE_KILOBYTES = 10240;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Server|null $server */
        $server = $this->attributes->get(ResolveAdminServer::REQUEST_ATTRIBUTE);

        return [
            'gallery_album_id' => ['nullable', 'integer', Rule::exists('gallery_albums', 'id')->where('server_id', $server?->id)],
            'caption' => ['required', 'string', 'max:2200'],
            'builder_name' => ['nullable', 'string', 'regex:/^[A-Za-z0-9_]{3,16}$/'],
            'images' => ['array', 'max:'.GalleryPost::MAX_MEDIA],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::MAX_IMAGE_KILOBYTES],
            'youtube_links' => ['nullable', 'string', 'max:2000'],
            'media' => ['array'],
            'media.*.sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'media.*.remove' => ['boolean'],
            'status' => ['required', Rule::in(['draft', 'publish'])],
            'published_at' => ['nullable', 'date'],
            'is_pinned' => ['boolean'],
            'comments_mode' => ['required', Rule::in(['open', 'until', 'closed'])],
            'comments_close_at' => ['nullable', 'required_if:comments_mode,until', 'date', 'after:now'],
        ];
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $invalidLinks = array_filter($this->youtubeLines(), fn (string $line): bool => GalleryMedia::youtubeIdFrom($line) === null);

                if ($invalidLinks !== []) {
                    $validator->errors()->add('youtube_links', 'Link YouTube tidak dikenali: '.Str::limit(implode(', ', $invalidLinks), 120));

                    return;
                }

                /** @var GalleryPost|null $post */
                $post = $this->route('galleryPost');
                $removedIds = collect($this->input('media', []))->filter(fn ($media): bool => (bool) ($media['remove'] ?? false))->keys();
                $keptCount = $post ? $post->media()->whereNotIn('id', $removedIds)->count() : 0;
                $total = $keptCount + count($this->file('images', [])) + count($this->youtubeIds());

                if ($total === 0) {
                    $validator->errors()->add('images', 'Postingan butuh minimal 1 foto atau video.');
                } elseif ($total > GalleryPost::MAX_MEDIA) {
                    $validator->errors()->add('images', 'Maksimal '.GalleryPost::MAX_MEDIA." foto/video per postingan (sekarang {$total}).");
                }
            },
        ];
    }

    /**
     * ID video YouTube dari isian link (satu per baris), tanpa duplikat.
     *
     * @return list<string>
     */
    public function youtubeIds(): array
    {
        return array_values(array_unique(array_filter(array_map(GalleryMedia::youtubeIdFrom(...), $this->youtubeLines()))));
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'gallery_album_id' => 'album',
            'caption' => 'keterangan',
            'builder_name' => 'nickname pembuat',
            'images' => 'foto',
            'images.*' => 'foto',
            'youtube_links' => 'link YouTube',
            'published_at' => 'waktu terbit',
            'comments_close_at' => 'batas waktu komentar',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'builder_name.regex' => 'Nickname pembuat harus 3–16 huruf, angka, atau _.',
            'comments_close_at.required_if' => 'Isi sampai kapan komentar dibuka.',
            'comments_close_at.after' => 'Batas waktu komentar harus di masa depan. Pilih "Tutup" untuk menutup sekarang.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $media = collect($this->input('media', []))
            ->map(fn ($item): array => ['sort_order' => $item['sort_order'] ?? null, 'remove' => filter_var($item['remove'] ?? false, FILTER_VALIDATE_BOOL)])
            ->all();

        $this->merge([
            'builder_name' => filled($this->input('builder_name')) ? trim((string) $this->input('builder_name')) : null,
            'is_pinned' => $this->boolean('is_pinned'),
            'media' => $media,
        ]);
    }

    /**
     * @return list<string>
     */
    private function youtubeLines(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $this->input('youtube_links')) ?: [])));
    }
}
