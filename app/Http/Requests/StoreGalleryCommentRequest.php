<?php

namespace App\Http\Requests;

use App\Models\GalleryComment;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Komentar / balasan pemain di postingan gallery. Jebakan bot (kolom tersembunyi + token waktu) sama dengan komentar berita.
 */
class StoreGalleryCommentRequest extends StoreNewsCommentRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'min:2', 'max:'.GalleryComment::MAX_LENGTH],
            'parent_id' => ['nullable', 'integer'],
        ];
    }
}
