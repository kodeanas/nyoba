<?php

namespace Database\Seeders;

use App\Models\Server;
use App\Models\Setting;
use App\RuleSectionType;
use Illuminate\Database\Seeder;

/**
 * Isi awal halaman Rules EvertaleMC. Hanya berjalan bila server belum punya bagian rules,
 * jadi isi yang sudah diubah admin tidak tertimpa.
 */
class RuleSectionSeeder extends Seeder
{
    public function run(): void
    {
        $server = Server::query()->where('slug', 'evertalemc')->firstOrFail();

        if ($server->ruleSections()->exists()) {
            return;
        }

        if (blank($server->rules_intro)) {
            $server->update(['rules_intro' => 'Main di EvertaleMC berarti kamu setuju dengan aturan di bawah. Aturan bisa berubah sewaktu-waktu, '
                .'dan staff boleh menindak hal yang belum tertulis kalau jelas merugikan pemain lain.']);
        }

        foreach ($this->sections() as $sortOrder => $section) {
            $server->ruleSections()->create([
                ...$section,
                'sort_order' => $sortOrder + 1,
                'is_active' => true,
            ]);
        }
    }

    /**
     * @return list<array{title: string, type: RuleSectionType, rules?: list<array{text: string, punishment: string|null}>, body?: string}>
     */
    private function sections(): array
    {
        $rules = fn (array $items): array => array_map(fn (array $item): array => ['text' => $item[0], 'punishment' => $item[1]], $items);

        $discordUrl = Setting::get(Setting::SOCIAL_DISCORD_URL);
        $discord = $discordUrl ? "[Discord]({$discordUrl})" : 'Discord';

        return [
            ['title' => 'Umum', 'type' => RuleSectionType::Rules, 'rules' => $rules([
                ['Hormati pemain lain dan staff. SARA, pelecehan, dan ancaman tidak ditoleransi.', 'Ban 7 hari sampai permanen'],
                ['Akun alt boleh, tapi jangan dipakai untuk menghindari hukuman.', 'Ban semua akun'],
                ['Keputusan staff final. Kalau keberatan, ajukan banding, jangan ribut di chat.', 'Peringatan'],
                ['Jangan menyamar jadi staff atau YouTuber partner.', 'Mute 1 hari'],
            ])],
            ['title' => 'Chat', 'type' => RuleSectionType::Rules, 'rules' => $rules([
                ['Jangan spam, flood, atau full caps.', 'Mute 30 menit'],
                ['Jaga omongan. Kata kasar berlebihan dan konten 18+ dilarang.', 'Mute 6 jam'],
                ['Dilarang promosi server lain atau kirim link aneh.', 'Ban 3 hari'],
                ['Jangan sebar data pribadi orang lain.', 'Ban permanen'],
            ])],
            ['title' => 'Gameplay & PvP', 'type' => RuleSectionType::Rules, 'rules' => $rules([
                ['PvP cuma di world atau area yang memang PvP.', 'Jail 30 menit'],
                ['Spawn kill, trap di spawn, dan combat log dilarang.', 'Jail 1 jam'],
                ['Nemu bug atau cara dupe? Lapor ke staff, jangan dipakai. Yang lapor dapat hadiah.', 'Ban 7 hari + reset item'],
                ['AFK farm boleh, macro dan auto-clicker tidak.', 'Kick'],
            ])],
            ['title' => 'Bangunan & Claim', 'type' => RuleSectionType::Rules, 'rules' => $rules([
                ['Griefing, ngambil barang dari claim orang, atau ngerusak bangunan orang dilarang.', 'Ban 3 hari + rollback'],
                ['Bangunan berbau SARA atau 18+ akan dihapus.', 'Ban 1 hari'],
                ['Redstone clock dan farm mob raksasa bikin lag. Secukupnya saja.', 'Mesin dihapus'],
                ['Claim yang ditinggal lebih dari 30 hari bisa dihapus staff.', null],
            ])],
            ['title' => 'Cheat & Mod', 'type' => RuleSectionType::Rules, 'rules' => $rules([
                ['Hacked client apa pun (killaura, fly, x-ray, ESP, dll).', 'Ban permanen'],
                ['Resource pack x-ray juga termasuk cheat.', 'Ban 14 hari'],
                ['Menolak screenshare dari staff dianggap pakai cheat.', 'Ban permanen'],
            ])],
            ['title' => 'Trading & Store', 'type' => RuleSectionType::Rules, 'rules' => $rules([
                ['Scam saat trading. Simpan screenshot chat kalau mau lapor.', 'Ban 7 hari + ganti rugi'],
                ['Jual-beli item, akun, atau Coin pakai uang asli di luar store resmi.', 'Ban permanen'],
                ['Pembelian di store tidak bisa di-refund, kecuali pesanan ditolak admin.', null],
                ['Chargeback atau membatalkan pembayaran sepihak.', 'Ban permanen'],
            ])],
            ['title' => 'Sanksi berulang', 'type' => RuleSectionType::Text, 'body' => 'Sanksi di atas berlaku untuk pelanggaran pertama. Kalau diulang, sanksinya naik satu tingkat: '
                ."peringatan, lalu mute atau jail, lalu ban sementara, sampai ban permanen.\n\nPelanggaran berat bisa langsung ban tanpa peringatan."],
            ['title' => 'Mod yang boleh & tidak', 'type' => RuleSectionType::Text, 'body' => implode("\n", [
                '**Boleh**',
                '',
                '- OptiFine, Sodium, Iris',
                '- Minimap tanpa radar mob/pemain',
                '- Shader dan resource pack biasa',
                '- Replay Mod',
                '',
                '**Tidak boleh**',
                '',
                '- Hacked client',
                '- X-ray (mod maupun texture)',
                '- Auto-clicker, macro',
                '- Freecam, Baritone',
                '',
                'Ragu soal mod lain? Tanya staff dulu sebelum dipakai.',
            ])],
            ['title' => 'Lapor & banding', 'type' => RuleSectionType::Text, 'body' => implode("\n\n", [
                'Lihat pemain melanggar? Ketik `/report <nickname> <alasan>` di game, atau buat tiket di Discord dengan bukti screenshot atau video.',
                "Merasa dihukum tidak adil? Buka tiket banding di {$discord}. Tulis nickname, kapan kejadiannya, dan alasanmu. Banding dibalas paling lama 3 hari.",
            ])],
        ];
    }
}
