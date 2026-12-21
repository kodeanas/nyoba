<?php

namespace App\Http\Requests\Admin;

use App\Models\Server;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filter analitik penjualan dashboard: periode cepat atau rentang tanggal sendiri, dan server (kosong = semua server).
 */
class DashboardRequest extends FormRequest
{
    /** Pilihan periode cepat: kunci query => label. */
    public const PERIODS = [
        'hari-ini' => 'Hari ini',
        '7-hari' => '7 hari',
        '30-hari' => '30 hari',
        'bulan-ini' => 'Bulan ini',
        'bulan-lalu' => 'Bulan lalu',
        'tahun-ini' => 'Tahun ini',
    ];

    public const DEFAULT_PERIOD = '30-hari';

    /** Filter tidak valid: kembali ke dashboard bawaan (bukan ke URL sebelumnya yang mungkin berisi filter yang sama). */
    protected $redirectRoute = 'admin.dashboard';

    /** Rentang tanggal sendiri paling panjang. */
    public const MAX_CUSTOM_DAYS = 366;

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
            'periode' => ['nullable', Rule::in(array_keys(self::PERIODS))],
            'dari' => ['nullable', 'date_format:Y-m-d', 'required_with:sampai', 'before_or_equal:today'],
            'sampai' => ['nullable', 'date_format:Y-m-d', 'required_with:dari', 'after_or_equal:dari', 'before_or_equal:today'],
            'server' => ['nullable', 'string', Rule::exists(Server::class, 'slug')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'dari.required_with' => 'Isi tanggal mulai dan tanggal akhir.',
            'sampai.required_with' => 'Isi tanggal mulai dan tanggal akhir.',
            'sampai.after_or_equal' => 'Tanggal akhir harus sama atau setelah tanggal mulai.',
            'dari.before_or_equal' => 'Tanggal tidak boleh di masa depan.',
            'sampai.before_or_equal' => 'Tanggal tidak boleh di masa depan.',
        ];
    }

    /**
     * Rentang tanggal sendiri dipakai bila diisi; selain itu periode cepat (bawaan 30 hari terakhir).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function range(): array
    {
        $today = CarbonImmutable::today();

        if ($this->isCustomRange()) {
            $from = CarbonImmutable::createFromFormat('Y-m-d', $this->validated('dari'))->startOfDay();
            $to = CarbonImmutable::createFromFormat('Y-m-d', $this->validated('sampai'))->startOfDay();

            return [max($from, $to->subDays(self::MAX_CUSTOM_DAYS - 1)), $to];
        }

        return match ($this->period()) {
            'hari-ini' => [$today, $today],
            '7-hari' => [$today->subDays(6), $today],
            'bulan-ini' => [$today->startOfMonth(), $today],
            'bulan-lalu' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            'tahun-ini' => [$today->startOfYear(), $today],
            default => [$today->subDays(29), $today],
        };
    }

    public function isCustomRange(): bool
    {
        return filled($this->validated('dari')) && filled($this->validated('sampai'));
    }

    public function period(): string
    {
        return $this->validated('periode') ?? self::DEFAULT_PERIOD;
    }

    public function selectedServer(): ?Server
    {
        $slug = $this->validated('server');

        return $slug === null ? null : Server::query()->where('slug', $slug)->first();
    }
}
