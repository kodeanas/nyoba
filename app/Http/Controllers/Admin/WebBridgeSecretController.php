<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveAdminServer;
use App\Models\Server;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WebBridgeSecretController extends Controller
{
    private const SECRET_LENGTH = 48;

    /** Label plugin untuk pesan sukses. */
    private const PLUGIN_NAMES = [
        'statistic' => 'EvertaleWebStatistic',
        'store' => 'EvertaleStore',
    ];

    /**
     * Buat secret plugin baru untuk server yang sedang dikelola. Secret lama langsung tidak berlaku,
     * jadi plugin di server itu harus diisi secret baru lalu di-reload.
     */
    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'plugin' => ['required', 'string', Rule::in(array_keys(Server::WEBBRIDGE_SECRETS))],
        ]);

        /** @var Server $server */
        $server = $request->attributes->get(ResolveAdminServer::REQUEST_ATTRIBUTE);
        [$column] = Server::WEBBRIDGE_SECRETS[$validated['plugin']];

        if ($server->usesEnvWebbridgeSecret($validated['plugin'])) {
            return redirect()->to(route('admin.server-status').'#pengaturan-plugin')
                ->withErrors(['plugin' => "Secret {$server->name} diatur dari environment dan tidak bisa diganti dari panel."]);
        }

        $server->forceFill([$column => Str::random(self::SECRET_LENGTH)])->save();

        return redirect()->to(route('admin.server-status').'#pengaturan-plugin')
            ->with('status', 'Secret '.self::PLUGIN_NAMES[$validated['plugin']]." untuk {$server->name} sudah dibuat. Salin ke config.yml plugin lalu jalankan reload.");
    }
}
