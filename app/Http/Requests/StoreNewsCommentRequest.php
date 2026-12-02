<?php

namespace App\Http\Requests;

use App\Models\NewsComment;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Validator;

/**
 * Komentar pemain di berita. Selain validasi biasa ada 2 jebakan bot:
 * kolom tersembunyi "website" harus kosong, dan form harus sudah terbuka minimal beberapa detik (token waktu terenkripsi).
 */
class StoreNewsCommentRequest extends FormRequest
{
    /** Form yang dikirim lebih cepat dari ini setelah halaman dibuka dianggap bot. */
    public const MINIMUM_FILL_SECONDS = 3;

    public const HONEYPOT_FIELD = 'website';

    public const TIMESTAMP_FIELD = 'form_token';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Token waktu untuk form komentar (dirender di halaman berita).
     */
    public static function formToken(): string
    {
        return Crypt::encryptString((string) now()->timestamp);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'min:2', 'max:'.NewsComment::MAX_LENGTH],
        ];
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (filled($this->input(self::HONEYPOT_FIELD)) || ! $this->wasFilledByHuman()) {
                    $validator->errors()->add('body', 'Komentar gagal dikirim. Tunggu sebentar lalu coba lagi.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['body' => 'komentar'];
    }

    protected function prepareForValidation(): void
    {
        $body = preg_replace("/\n{3,}/", "\n\n", str_replace("\r\n", "\n", trim((string) $this->input('body'))));

        $this->merge(['body' => $body]);
    }

    private function wasFilledByHuman(): bool
    {
        try {
            $renderedAt = (int) Crypt::decryptString((string) $this->input(self::TIMESTAMP_FIELD));
        } catch (DecryptException) {
            return false;
        }

        return now()->timestamp - $renderedAt >= self::MINIMUM_FILL_SECONDS;
    }
}
