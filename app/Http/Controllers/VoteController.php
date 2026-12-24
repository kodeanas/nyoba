<?php

namespace App\Http\Controllers;

use App\Models\Server;
use App\Services\VoteParty;
use Illuminate\View\View;

/**
 * Halaman Vote tiap server: Vote Party (dummy), daftar situs vote dari admin, dan cara vote.
 */
class VoteController extends Controller
{
    public function __invoke(VoteParty $voteParty): View
    {
        $server = Server::currentOrFail();

        return view('vote', [
            'server' => $server,
            'voteSites' => $server->voteSites()->active()->ordered()->get(),
            'voteParty' => $voteParty->status(),
        ]);
    }
}
