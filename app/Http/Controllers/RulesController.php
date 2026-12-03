<?php

namespace App\Http\Controllers;

use App\Models\Server;
use Illuminate\View\View;

/**
 * Halaman Rules publik. Isinya diatur admin di menu "Rules".
 */
class RulesController extends Controller
{
    public function __invoke(): View
    {
        $server = Server::current();

        return view('rules', [
            'server' => $server,
            'sections' => $server?->ruleSections()->active()->ordered()->get() ?? collect(),
        ]);
    }
}
