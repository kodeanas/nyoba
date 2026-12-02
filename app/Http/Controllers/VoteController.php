<?php

namespace App\Http\Controllers;

use App\Models\Server;
use App\Services\VoteParty;
use Illuminate\View\View;

/**
 * Halaman Vote EvertaleMC: Vote Party (dummy), daftar situs vote dari admin, dan cara vote.
 */
class VoteController extends Controller
{
    public function __invoke(VoteParty $voteParty): View
    {
        $server = Server::query()->where('slug', StoreController::SERVER_SLUG)->firstOrFail();

        return view('vote', [
            'server' => $server,
            'voteSites' => $server->voteSites()->active()->ordered()->get(),
            'voteParty' => $voteParty->status(),
        ]);
    }
}
