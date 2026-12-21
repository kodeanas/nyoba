<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DashboardRequest;
use App\Models\Server;
use App\PaymentGateway;
use App\Services\SalesAnalytics;
use Illuminate\View\View;

/**
 * Dashboard admin: analitik penjualan seluruh network (atau satu server), lengkap dengan biaya penyedia pembayaran.
 */
class DashboardController extends Controller
{
    public function __invoke(DashboardRequest $request, SalesAnalytics $analytics): View
    {
        [$from, $to] = $request->range();
        $server = $request->selectedServer();

        return view('admin.dashboard.index', [
            'report' => $analytics->report($from, $to, $server),
            'from' => $from,
            'to' => $to,
            'periods' => DashboardRequest::PERIODS,
            'selectedPeriod' => $request->isCustomRange() ? null : $request->period(),
            'selectedServer' => $server,
            'servers' => Server::query()->ordered()->get(),
            'activeGateway' => PaymentGateway::active(),
        ]);
    }
}
