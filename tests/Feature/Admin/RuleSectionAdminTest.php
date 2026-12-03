<?php

namespace Tests\Feature\Admin;

use App\Http\Middleware\ResolveAdminServer;
use App\Models\RuleSection;
use App\Models\Server;
use App\Models\User;
use App\RuleSectionType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RuleSectionAdminTest extends TestCase
{
    use RefreshDatabase;

    private Server $evertale;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        $this->evertale = Server::factory()->create(['name' => 'EvertaleMC', 'slug' => 'evertalemc', 'sort_order' => 1]);
    }

    public function test_index_lists_sections_of_the_current_server(): void
    {
        RuleSection::factory()->for($this->evertale)->create(['title' => 'Chat']);
        RuleSection::factory()->for(Server::factory()->create(['sort_order' => 2]))->create(['title' => 'Aturan Server Lain']);

        $this->get(route('admin.rules.index'))
            ->assertOk()
            ->assertSee('Chat')
            ->assertDontSee('Aturan Server Lain');
    }

    public function test_rule_list_section_is_created_without_blank_rows(): void
    {
        $this->post(route('admin.rules.store'), [
            'title' => 'Chat',
            'type' => 'rules',
            'rules' => [
                ['text' => ' Jangan spam. ', 'punishment' => 'Mute 30 menit'],
                ['text' => '', 'punishment' => ''],
                ['text' => 'Jaga omongan.', 'punishment' => ''],
            ],
            'body' => 'diabaikan',
            'sort_order' => 2,
            'is_active' => '1',
        ])->assertRedirect(route('admin.rules.index'));

        $section = $this->evertale->ruleSections()->sole();
        $this->assertSame(RuleSectionType::Rules, $section->type);
        $this->assertSame([
            ['text' => 'Jangan spam.', 'punishment' => 'Mute 30 menit'],
            ['text' => 'Jaga omongan.', 'punishment' => null],
        ], $section->rules);
        $this->assertNull($section->body);
        $this->assertNotNull($this->evertale->refresh()->rules_updated_at);
    }

    public function test_text_section_stores_markdown_body_only(): void
    {
        $this->post(route('admin.rules.store'), [
            'title' => 'Lapor & banding',
            'type' => 'text',
            'rules' => [['text' => 'diabaikan', 'punishment' => '']],
            'body' => 'Buka tiket di **Discord**.',
            'sort_order' => 9,
        ])->assertRedirect();

        $section = $this->evertale->ruleSections()->sole();
        $this->assertNull($section->rules);
        $this->assertSame('Buka tiket di **Discord**.', $section->body);
        $this->assertFalse($section->is_active);
    }

    public function test_rule_list_needs_at_least_one_rule_and_punishment_alone_is_not_enough(): void
    {
        $this->post(route('admin.rules.store'), ['title' => 'Chat', 'type' => 'rules', 'rules' => [], 'sort_order' => 1])
            ->assertSessionHasErrors('rules');

        $this->post(route('admin.rules.store'), ['title' => 'Chat', 'type' => 'rules', 'rules' => [['text' => '', 'punishment' => 'Ban']], 'sort_order' => 1])
            ->assertSessionHasErrors('rules.0.text');

        $this->post(route('admin.rules.store'), ['title' => 'Mod', 'type' => 'text', 'body' => '', 'sort_order' => 1])
            ->assertSessionHasErrors('body');

        $this->assertDatabaseCount('rule_sections', 0);
    }

    public function test_section_can_be_updated_and_deleted(): void
    {
        $section = RuleSection::factory()->for($this->evertale)->create(['title' => 'Chat']);

        $this->put(route('admin.rules.update', $section), [
            'title' => 'Chat & Suara',
            'type' => 'rules',
            'rules' => [['text' => 'Jangan teriak di voice.', 'punishment' => 'Mute 1 jam']],
            'sort_order' => 3,
            'is_active' => '1',
        ])->assertRedirect(route('admin.rules.index'));

        $this->assertSame('Chat & Suara', $section->refresh()->title);
        $this->assertCount(1, $section->rules);

        $this->delete(route('admin.rules.destroy', $section))->assertRedirect(route('admin.rules.index'));
        $this->assertModelMissing($section);
    }

    public function test_sections_of_another_server_cannot_be_touched(): void
    {
        $otherSection = RuleSection::factory()->for(Server::factory()->create(['sort_order' => 2]))->create();

        $this->get(route('admin.rules.edit', $otherSection))->assertNotFound();
        $this->delete(route('admin.rules.destroy', $otherSection))->assertNotFound();
        $this->assertModelExists($otherSection);
    }

    public function test_intro_is_saved_for_the_current_server(): void
    {
        $jackals = Server::factory()->create(['slug' => 'jackalsid', 'sort_order' => 2]);

        $this->withSession([ResolveAdminServer::SESSION_KEY => $jackals->id])
            ->put(route('admin.rules.intro'), ['rules_intro' => 'Aturan JackalsID.'])
            ->assertRedirect(route('admin.rules.index'));

        $this->assertSame('Aturan JackalsID.', $jackals->refresh()->rules_intro);
        $this->assertNull($this->evertale->refresh()->rules_intro);
    }

    public function test_guests_cannot_open_the_rules_admin(): void
    {
        auth()->logout();

        $this->get(route('admin.rules.index'))->assertRedirect(route('admin.login'));
    }
}
