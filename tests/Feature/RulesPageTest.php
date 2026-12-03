<?php

namespace Tests\Feature;

use App\Models\RuleSection;
use App\Models\Server;
use Database\Seeders\RuleSectionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RulesPageTest extends TestCase
{
    use RefreshDatabase;

    private Server $evertale;

    protected function setUp(): void
    {
        parent::setUp();

        $this->evertale = Server::factory()->create(['slug' => 'evertalemc', 'rules_intro' => 'Main di sini berarti setuju.']);
    }

    public function test_page_shows_active_sections_in_order_with_numbered_rules(): void
    {
        RuleSection::factory()->for($this->evertale)->create([
            'title' => 'Chat', 'sort_order' => 2,
            'rules' => [['text' => 'Jangan spam.', 'punishment' => 'Mute 30 menit'], ['text' => 'Jangan doxxing.', 'punishment' => 'Ban permanen']],
        ]);
        RuleSection::factory()->for($this->evertale)->create(['title' => 'Umum', 'sort_order' => 1, 'rules' => [['text' => 'Hormati staff.', 'punishment' => null]]]);
        RuleSection::factory()->for($this->evertale)->text('Buka tiket di **Discord**.')->create(['title' => 'Banding', 'sort_order' => 3]);
        RuleSection::factory()->for($this->evertale)->inactive()->create(['title' => 'Draf Tersembunyi']);

        $this->get(route('evertalemc.rules'))
            ->assertOk()
            ->assertSee('Main di sini berarti setuju.')
            ->assertSeeInOrder(['Umum', 'Chat', 'Banding'])
            ->assertSeeInOrder(['2.1', 'Jangan spam.', 'Sanksi: Mute 30 menit', '2.2', 'Jangan doxxing.'])
            ->assertSee('<strong>Discord</strong>', false)
            ->assertSee('text-red-300', false)
            ->assertSee('Terakhir diubah')
            ->assertDontSee('Draf Tersembunyi');
    }

    public function test_markdown_in_text_sections_cannot_inject_html(): void
    {
        RuleSection::factory()->for($this->evertale)->text('<script>alert(1)</script> [klik](javascript:alert(1))')->create(['title' => 'Teks']);

        $this->get(route('evertalemc.rules'))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('javascript:alert', false);
    }

    public function test_empty_rules_page_still_renders(): void
    {
        $this->get(route('evertalemc.rules'))->assertOk()->assertSee('Rules belum ditulis');
    }

    public function test_seeder_fills_the_default_rules_once(): void
    {
        $this->seed(RuleSectionSeeder::class);
        $this->evertale->ruleSections()->where('title', 'Chat')->update(['title' => 'Chat (diedit admin)']);

        $this->seed(RuleSectionSeeder::class);

        $this->assertSame(9, $this->evertale->ruleSections()->count());
        $this->assertTrue($this->evertale->ruleSections()->where('title', 'Chat (diedit admin)')->exists());
        $this->get(route('evertalemc.rules'))->assertOk()->assertSee('Hacked client apa pun');
    }
}
