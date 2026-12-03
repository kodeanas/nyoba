<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveAdminServer;
use App\Http\Requests\Admin\RuleSectionRequest;
use App\Models\RuleSection;
use App\Models\Server;
use App\RuleSectionType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Isi halaman Rules server yang sedang dikelola: pengantar + bagian-bagian (daftar aturan / teks bebas).
 */
class RuleSectionController extends Controller
{
    public function index(Request $request): View
    {
        $server = $this->currentServer($request);

        return view('admin.rules.index', [
            'server' => $server,
            'sections' => $server->ruleSections()->ordered()->get(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('admin.rules.create', [
            'ruleSection' => new RuleSection([
                'type' => RuleSectionType::Rules,
                'rules' => [['text' => '', 'punishment' => '']],
                'sort_order' => (int) $this->currentServer($request)->ruleSections()->max('sort_order') + 1,
                'is_active' => true,
            ]),
        ]);
    }

    public function store(RuleSectionRequest $request): RedirectResponse
    {
        $ruleSection = $this->currentServer($request)->ruleSections()->create($request->sectionAttributes());

        return redirect()->route('admin.rules.index')
            ->with('status', "Bagian {$ruleSection->title} berhasil ditambahkan.");
    }

    public function edit(Request $request, RuleSection $ruleSection): View
    {
        $this->ensureBelongsToCurrentServer($request, $ruleSection);

        return view('admin.rules.edit', ['ruleSection' => $ruleSection]);
    }

    public function update(RuleSectionRequest $request, RuleSection $ruleSection): RedirectResponse
    {
        $this->ensureBelongsToCurrentServer($request, $ruleSection);

        $ruleSection->update($request->sectionAttributes());

        return redirect()->route('admin.rules.index')
            ->with('status', "Bagian {$ruleSection->title} berhasil diperbarui.");
    }

    public function destroy(Request $request, RuleSection $ruleSection): RedirectResponse
    {
        $this->ensureBelongsToCurrentServer($request, $ruleSection);

        $ruleSection->delete();

        return redirect()->route('admin.rules.index')
            ->with('status', "Bagian {$ruleSection->title} berhasil dihapus.");
    }

    public function updateIntro(Request $request): RedirectResponse
    {
        $validated = $request->validate(
            ['rules_intro' => ['nullable', 'string', 'max:1000']],
            [],
            ['rules_intro' => 'pengantar'],
        );

        $this->currentServer($request)->update([
            'rules_intro' => $validated['rules_intro'] ?? null,
            'rules_updated_at' => now(),
        ]);

        return redirect()->route('admin.rules.index')->with('status', 'Pengantar rules berhasil disimpan.');
    }

    private function currentServer(Request $request): Server
    {
        $server = $request->attributes->get(ResolveAdminServer::REQUEST_ATTRIBUTE);

        abort_unless($server instanceof Server, 404, 'Belum ada server. Jalankan seeder server terlebih dahulu.');

        return $server;
    }

    private function ensureBelongsToCurrentServer(Request $request, RuleSection $ruleSection): void
    {
        abort_unless($ruleSection->server_id === $this->currentServer($request)->id, 404);
    }
}
