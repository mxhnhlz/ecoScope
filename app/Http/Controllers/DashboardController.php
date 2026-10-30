<?php

namespace App\Http\Controllers;

use App\Models\ImportBatch;
use App\Services\AnalyticsService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(AnalyticsService $analytics): View
    {
        return view('dashboard', [
            'report' => $analytics->report(),
            'lastImport' => $analytics->lastImport(),
            'recentImports' => ImportBatch::latest('id')->limit(5)->get(),
        ]);
    }
}
