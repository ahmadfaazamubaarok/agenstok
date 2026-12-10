<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\PlatformDashboardService;

class DashboardController extends BaseController
{
    public function index(): string
    {
        $stats = (new PlatformDashboardService())->getStats();

        return view('admin/dashboard', [
            'title' => 'Dashboard Platform',
            'stats' => $stats,
        ]);
    }
}
