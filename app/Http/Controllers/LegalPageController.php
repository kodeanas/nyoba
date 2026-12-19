<?php

namespace App\Http\Controllers;

use App\LegalPage;
use App\Models\NewsPost;
use Illuminate\Support\HtmlString;
use Illuminate\View\View;

/**
 * Syarat & Ketentuan, Kebijakan Privasi, dan Refund Policy. Tetap bisa dibuka saat maintenance.
 */
class LegalPageController extends Controller
{
    public function __invoke(LegalPage $legalPage): View
    {
        return view('legal.show', [
            'page' => $legalPage,
            'bodyHtml' => new HtmlString(NewsPost::renderMarkdown($legalPage->body())),
        ]);
    }
}
