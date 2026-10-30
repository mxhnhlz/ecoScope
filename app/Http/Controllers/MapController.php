<?php

namespace App\Http\Controllers;

use App\Http\Requests\ObservationFilterRequest;
use App\Models\Observation;
use App\Models\Species;
use App\Services\FilterOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class MapController extends Controller
{
    public function index(ObservationFilterRequest $request, FilterOptions $options): View
    {
        $filters = $request->filters();

        return view('map.index', [
            'filters' => $filters,
            'selectedSpecies' => isset($filters['species_id']) ? Species::find($filters['species_id']) : null,
            'countries' => $options->countries(),
            'pointLimit' => config('ecoscope.map_point_limit'),
        ]);
    }

    /**
     * Точки для карты в формате JSON. Отдаём не больше заданного предела,
     * чтобы карта не перегружалась, и сообщаем, сколько точек подходит всего.
     */
    public function points(ObservationFilterRequest $request): JsonResponse
    {
        $limit = config('ecoscope.map_point_limit');

        $query = Observation::query()->filter($request->filters())->withCoordinates();

        $total = (clone $query)->count();

        $points = $query
            ->join('species', 'species.id', '=', 'observations.species_id')
            ->orderByDesc('observations.id')
            ->limit($limit)
            ->get([
                'observations.id', 'observations.latitude', 'observations.longitude',
                'observations.event_date', 'observations.year', 'observations.month',
                'observations.country_code', 'species.scientific_name',
                'species.vernacular_name_ru', 'species.vernacular_name',
            ])
            ->map(fn (Observation $observation) => [
                'id' => $observation->id,
                'lat' => $observation->latitude,
                'lng' => $observation->longitude,
                // Сначала русское название, научное — второй строкой.
                'name' => $observation->vernacular_name_ru ?: ($observation->vernacular_name ?: $observation->scientific_name),
                'scientificName' => $observation->scientific_name,
                'date' => $observation->date_label,
                'country' => $observation->country_name,
                'url' => route('observations.show', $observation->id),
            ]);

        return response()->json([
            'total' => $total,
            'limit' => $limit,
            'points' => $points,
        ]);
    }
}
