<?php

namespace App\Http\Controllers;

use App\Http\Requests\AnalysisRequest;
use App\Http\Requests\ObservationFilterRequest;
use App\Http\Requests\SaveAnalysisRequest;
use App\Models\SavedAnalysis;
use App\Models\Species;
use App\Services\Analytics\AnalyticsExport;
use App\Services\Analytics\GeographyAnalysis;
use App\Services\Analytics\QualityAnalysis;
use App\Services\Analytics\SpeciesComparison;
use App\Services\Analytics\TrendAnalysis;
use App\Services\AnalyticsService;
use App\Services\FilterOptions;
use App\Support\Csv;
use App\Support\FilterDescription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalyticsController extends Controller
{
    public function index(ObservationFilterRequest $request, AnalyticsService $analytics, FilterOptions $options): View
    {
        $filters = $request->filters();

        return view('analytics.index', [
            'filters' => $filters,
            'report' => $analytics->report($filters),
            'countries' => $options->countries(),
            'basisTypes' => $options->basisTypes(),
            'selectedSpecies' => $this->selectedSpecies($filters),
            'savedAnalyses' => $this->savedAnalyses('overview'),
        ]);
    }

    /**
     * Данные для графиков в формате JSON — их запрашивает JavaScript
     * при изменении фильтров, без перезагрузки страницы.
     */
    public function data(ObservationFilterRequest $request, AnalyticsService $analytics): JsonResponse
    {
        return response()->json($analytics->report($request->filters()));
    }

    /**
     * Сравнение двух и более видов.
     */
    public function compare(AnalysisRequest $request, SpeciesComparison $comparison, FilterOptions $options): View
    {
        $speciesIds = $request->speciesIds();
        $filters = $this->withoutSpecies($request->filters());

        return view('analytics.compare', [
            'parameters' => $request->parameters(),
            'filters' => $filters,
            'selectedList' => Species::whereIn('id', $speciesIds)->get()->sortBy(fn (Species $item) => array_search($item->id, $speciesIds))->values(),
            'report' => count($speciesIds) > 0 ? $comparison->report($speciesIds, $filters) : null,
            'countries' => $options->countries(),
            'savedAnalyses' => $this->savedAnalyses('compare'),
        ]);
    }

    /**
     * Динамика по годам, сезонность, сравнение периодов и необычные годы.
     */
    public function trends(AnalysisRequest $request, TrendAnalysis $trends, FilterOptions $options): View
    {
        $filters = $request->filters();

        return view('analytics.trends', [
            'parameters' => $request->parameters(),
            'filters' => $filters,
            'periods' => $request->periods(),
            'report' => $trends->report($filters, $request->periods()),
            'selectedSpecies' => $this->selectedSpecies($filters),
            'countries' => $options->countries(),
            'savedAnalyses' => $this->savedAnalyses('trends'),
        ]);
    }

    /**
     * География: страны, регионы, сравнение территорий и карта плотности записей.
     */
    public function geography(AnalysisRequest $request, GeographyAnalysis $geography, FilterOptions $options): View
    {
        $filters = $request->filters();

        return view('analytics.geography', [
            'parameters' => $request->parameters(),
            'filters' => $filters,
            'territories' => $request->territories(),
            'report' => $geography->report($filters, $request->territories()),
            'selectedSpecies' => $this->selectedSpecies($filters),
            'countries' => $options->countries(),
            'regions' => $options->regions($filters['country'] ?? null),
            'savedAnalyses' => $this->savedAnalyses('geography'),
        ]);
    }

    /**
     * Полнота и качество данных выборки.
     */
    public function quality(AnalysisRequest $request, QualityAnalysis $quality, FilterOptions $options): View
    {
        $filters = $request->filters();

        return view('analytics.quality', [
            'parameters' => $request->parameters(),
            'filters' => $filters,
            'report' => $quality->report($filters),
            'selectedSpecies' => $this->selectedSpecies($filters),
            'countries' => $options->countries(),
            'basisTypes' => $options->basisTypes(),
            'savedAnalyses' => $this->savedAnalyses('quality'),
        ]);
    }

    /**
     * Экспорт результатов текущего анализа в CSV с описанием фильтров и датой формирования.
     */
    public function export(AnalysisRequest $request, AnalyticsExport $export): StreamedResponse
    {
        $type = $request->validate(['type' => ['nullable', Rule::in(array_keys(SavedAnalysis::TYPES))]])['type'] ?? 'overview';

        $filters = $type === 'compare' ? $this->withoutSpecies($request->filters()) : $request->filters();

        $rows = $export->rows($type, $request->parameters(), $filters, $request->speciesIds(), $request->territories(), $request->periods());

        return Csv::download("ecoscope-{$type}-".now()->format('Y-m-d').'.csv', function (callable $write) use ($rows) {
            foreach ($rows as $row) {
                $write($row);
            }
        });
    }

    public function save(SaveAnalysisRequest $request): RedirectResponse
    {
        $saved = SavedAnalysis::create([
            'name' => $request->validated('name'),
            'type' => $request->type(),
            'filters' => $request->parameters(),
        ]);

        return redirect($saved->url)->with('success', 'Параметры анализа сохранены.');
    }

    public function destroy(SavedAnalysis $savedAnalysis): RedirectResponse
    {
        $savedAnalysis->delete();

        return back()->with('success', 'Сохранённый отчёт удалён.');
    }

    /**
     * Сохранённые анализы: сначала того же вида, что открытая страница.
     */
    private function savedAnalyses(string $type)
    {
        return SavedAnalysis::orderByRaw('CASE WHEN type = ? THEN 0 ELSE 1 END', [$type])->latest('id')->get()
            ->each(fn (SavedAnalysis $saved) => $saved->setAttribute('description', FilterDescription::lines($saved->filters ?? [])));
    }

    private function selectedSpecies(array $filters): ?Species
    {
        return isset($filters['species_id']) ? Species::withCount('observations')->find($filters['species_id']) : null;
    }

    private function withoutSpecies(array $filters): array
    {
        unset($filters['species_id'], $filters['q']);

        return $filters;
    }
}
