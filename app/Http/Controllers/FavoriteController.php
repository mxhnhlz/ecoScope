<?php

namespace App\Http\Controllers;

use App\Models\Observation;
use App\Models\Species;
use Illuminate\View\View;

class FavoriteController extends Controller
{
    public function index(): View
    {
        return view('favorites.index', [
            'species' => Species::where('is_favorite', true)
                ->withCount('observations')
                ->orderBy('scientific_name')
                ->get(),
            'observations' => Observation::where('is_favorite', true)
                ->with('species')
                ->latest('updated_at')
                ->limit(100)
                ->get(),
        ]);
    }
}
