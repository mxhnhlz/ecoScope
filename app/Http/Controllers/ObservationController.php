<?php

namespace App\Http\Controllers;

use App\Http\Requests\ObservationFilterRequest;
use App\Models\Observation;
use App\Models\Species;
use App\Services\FilterOptions;
use App\Support\Csv;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ObservationController extends Controller
{
    // Какие столбцы стоят за каждым вариантом сортировки.
    private const SORT_COLUMNS = [
        'date' => ['observations.year', 'observations.month', 'observations.event_date'],
        'species' => ['species.scientific_name'],
        'country' => ['observations.country_code'],
        'added' => ['observations.created_at'],
    ];

    public function index(ObservationFilterRequest $request, FilterOptions $options): View
    {
        $filters = $request->filters();

        $query = Observation::query()
            ->filter($filters)
            ->join('species', 'species.id', '=', 'observations.species_id')
            ->select('observations.*')
            ->with('species');

        // Имена столбцов и направление берутся из проверенного списка,
        // поэтому подставлять их в запрос безопасно. Пустые значения — в конце.
        $direction = $request->direction() === 'asc' ? 'ASC' : 'DESC';

        foreach (self::SORT_COLUMNS[$request->sort()] as $column) {
            $query->orderByRaw("{$column} {$direction} NULLS LAST");
        }

        return view('observations.index', [
            'observations' => $query->orderBy('observations.id')->paginate(config('ecoscope.per_page'))->withQueryString(),
            'filters' => $filters,
            'filteredSpecies' => isset($filters['species_id']) ? Species::find($filters['species_id']) : null,
            'sort' => $request->sort(),
            'direction' => $request->direction(),
            'countries' => $options->countries(),
            'basisTypes' => $options->basisTypes(),
        ]);
    }

    public function show(Observation $observation): View
    {
        return view('observations.show', [
            'observation' => $observation->load('species', 'importBatch'),
        ]);
    }

    public function toggleFavorite(Observation $observation): RedirectResponse
    {
        $observation->update(['is_favorite' => ! $observation->is_favorite]);

        return back()->with('success', $observation->is_favorite
            ? 'Наблюдение добавлено в избранное.'
            : 'Наблюдение убрано из избранного.');
    }

    /**
     * Экспорт отфильтрованных наблюдений в CSV. Файл отдаётся потоком,
     * строка за строкой, поэтому большая выборка не занимает память целиком.
     */
    public function export(ObservationFilterRequest $request): StreamedResponse
    {
        $query = Observation::query()
            ->filter($request->filters())
            ->join('species', 'species.id', '=', 'observations.species_id')
            ->select('observations.*', 'species.scientific_name', 'species.vernacular_name_ru', 'species.vernacular_name')
            ->orderBy('observations.id')
            ->limit(config('ecoscope.export_row_limit'));

        $headers = [
            'GBIF ID', 'Русское название', 'Научное название', 'Английское название', 'Дата', 'Год', 'Месяц',
            'Код страны', 'Страна', 'Регион', 'Местность', 'Широта', 'Долгота',
            'Основание записи', 'Число особей', 'Наблюдатель', 'Набор данных',
            'Правообладатель', 'Лицензия', 'Ссылка GBIF', 'Исходная запись',
        ];

        return Csv::download('ecoscope-observations-'.now()->format('Y-m-d').'.csv', function (callable $write) use ($query, $headers) {
            $write($headers);

            foreach ($query->cursor() as $observation) {
                $write([
                    $observation->gbif_key,
                    $observation->vernacular_name_ru,
                    $observation->scientific_name,
                    $observation->vernacular_name,
                    $observation->event_date?->format('Y-m-d'),
                    $observation->year,
                    $observation->month,
                    $observation->country_code,
                    $observation->country_name,
                    $observation->state_province,
                    $observation->locality,
                    $observation->latitude,
                    $observation->longitude,
                    $observation->basis_label,
                    $observation->individual_count,
                    $observation->recorded_by,
                    $observation->dataset_name,
                    $observation->rights_holder,
                    $observation->license_label,
                    $observation->gbif_url,
                    $observation->source_url,
                ]);
            }
        });
    }
}
