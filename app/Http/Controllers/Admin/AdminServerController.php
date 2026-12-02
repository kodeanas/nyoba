<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveAdminServer;
use App\Models\Server;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminServerController extends Controller
{
    /**
     * Ganti server yang sedang dikelola, lalu kembali ke halaman index menu yang sedang dibuka.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'server_id' => ['required', 'integer', Rule::exists(Server::class, 'id')],
            'return_to' => ['nullable', 'string'],
        ]);

        $request->session()->put(ResolveAdminServer::SESSION_KEY, (int) $validated['server_id']);

        $returnTo = $validated['return_to'] ?? null;
        $isAdminUrl = is_string($returnTo) && str_starts_with($returnTo, route('admin.dashboard'));

        return redirect()->to($isAdminUrl ? $returnTo : route('admin.dashboard'));
    }
}
