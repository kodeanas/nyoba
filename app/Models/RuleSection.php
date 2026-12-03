<?php

namespace App\Models;

use App\RuleSectionType;
use Database\Factories\RuleSectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Satu bagian halaman Rules (mis. "Chat", "Cheat & Mod"). Setiap perubahan ikut memperbarui
 * tanggal "Terakhir diubah" milik servernya.
 */
#[Fillable(['server_id', 'title', 'type', 'rules', 'body', 'sort_order', 'is_active'])]
class RuleSection extends Model
{
    /** @use HasFactory<RuleSectionFactory> */
    use HasFactory;

    /** Batas jumlah aturan per bagian. */
    public const MAX_RULES = 50;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => RuleSectionType::class,
            'rules' => 'array',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        $touchServer = fn (self $section) => Server::query()->whereKey($section->server_id)->update(['rules_updated_at' => now()]);

        static::saved($touchServer);
        static::deleted($touchServer);
    }

    /**
     * @return BelongsTo<Server, $this>
     */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    /**
     * Bagian yang tampil di halaman Rules.
     *
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    public function isRuleList(): bool
    {
        return $this->type === RuleSectionType::Rules;
    }

    /**
     * Aturan yang sudah dirapikan; bagian teks bebas selalu kosong.
     *
     * @return list<array{text: string, punishment: string|null}>
     */
    public function ruleItems(): array
    {
        if (! $this->isRuleList()) {
            return [];
        }

        return array_values(array_filter(array_map(fn (mixed $rule): ?array => is_array($rule) && filled($rule['text'] ?? null) ? [
            'text' => (string) $rule['text'],
            'punishment' => filled($rule['punishment'] ?? null) ? (string) $rule['punishment'] : null,
        ] : null, $this->rules ?? [])));
    }

    /**
     * Sanksi berat (mengandung "permanen") ditandai merah di halaman Rules.
     */
    public static function isSeverePunishment(?string $punishment): bool
    {
        return $punishment !== null && Str::contains($punishment, 'permanen', ignoreCase: true);
    }

    public function renderedBody(): HtmlString
    {
        return new HtmlString(NewsPost::renderMarkdown((string) $this->body));
    }

    /**
     * Id anchor untuk daftar isi, mis. "cheat-mod". Id bagian dipakai bila judul tidak menghasilkan slug.
     */
    public function anchor(): string
    {
        return Str::slug($this->title) ?: 'bagian-'.$this->id;
    }
}
