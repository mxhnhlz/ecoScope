<?php

namespace App\Http\Controllers;

use App\Models\Species;
use App\Models\SpeciesName;
use App\Services\Analytics\GeographyAnalysis;
use App\Services\Analytics\QualityAnalysis;
use App\Services\Analytics\TrendAnalysis;
use App\Services\AnalyticsService;
use App\Services\SpeciesImageFinder;
use App\Services\VernacularNameUpdater;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SpeciesController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'class' => ['nullable', 'string', 'max:100'],
            'favorites' => ['nullable', 'boolean'],
            'photo' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'in:observations,name'],
        ]);

        $sort = $filters['sort'] ?? 'observations';

        $species = Species::query()
            ->withCount('observations')
            ->when($filters['q'] ?? null, fn ($query, $term) => $query->search($term))
            ->when($filters['class'] ?? null, fn ($query, $class) => $query->where('class_name', $class))
            ->when($request->boolean('favorites'), fn ($query) => $query->where('is_favorite', true))
            ->when($request->boolean('photo'), fn ($query) => $query->whereNotNull('image_thumbnail_url'))
            ->when($sort === 'observations', fn ($query) => $query->orderByDesc('observations_count'))
            // Сортировка «по названию» — по тому названию, которое пользователь видит первым.
            ->when($sort === 'name', fn ($query) => $query->orderByRaw('LOWER(COALESCE(vernacular_name_ru, vernacular_name, scientific_name))'.$this->russianCollation()))
            ->orderBy('scientific_name')
            ->paginate(config('ecoscope.species_per_page'))
            ->withQueryString();

        return view('species.index', [
            'species' => $species,
            'filters' => $filters,
            'sort' => $sort,
            'classes' => Species::whereNotNull('class_name')->distinct()->orderBy('class_name')->pluck('class_name'),
        ]);
    }

    /**
     * Подсказки для автодополнения: виды из нашей базы, у которых есть наблюдения.
     * Поиск по русскому, научному, английскому названию и сохранённым синонимам.
     */
    public function suggest(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:100'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
        ], [
            'q.required' => 'Введите название вида.',
            'q.min' => 'Введите не менее 2 символов.',
            'q.max' => 'Запрос не должен быть длиннее 100 символов.',
            'limit.*' => 'Неверное число подсказок.',
        ]);

        $term = trim(preg_replace('/\s+/u', ' ', $validated['q']));
        $prefix = addcslashes($term, '%_\\').'%';

        $species = Species::query()
            ->search($term)
            ->whereHas('observations')
            ->withCount('observations')
            // Сначала названия, которые начинаются с введённого текста.
            ->orderByRaw(
                'CASE WHEN species.vernacular_name_ru ILIKE ? OR species.scientific_name ILIKE ? OR species.vernacular_name ILIKE ? THEN 0 ELSE 1 END',
                [$prefix, $prefix, $prefix],
            )
            ->orderByDesc('observations_count')
            ->orderBy('scientific_name')
            ->limit($validated['limit'] ?? 10)
            ->get();

        return response()->json([
            'query' => $term,
            'results' => $species->map(fn (Species $item) => $item->toSuggestion())->values(),
        ]);
    }

    public function show(
        Species $species,
        AnalyticsService $analytics,
        TrendAnalysis $trends,
        GeographyAnalysis $geography,
        QualityAnalysis $quality,
    ): View {
        $filters = ['species_id' => $species->id];
        $summary = $analytics->summary($filters);
        $qualityReport = $quality->report($filters);

        return view('species.show', [
            'species' => $species,
            'summary' => $summary,
            'quality' => $qualityReport,
            'countries' => $geography->countries($filters, $summary['total'], 8),
            'regions' => $geography->regions($filters, $summary['total'], 8),
            'byYear' => $trends->byYear($filters),
            'byMonth' => $trends->byMonth($filters),
            'grid' => $geography->grid($filters, 1.0, 2000),
            'lastImportedAt' => $species->observations()->max('created_at'),
            'russianNames' => $species->names()->where('kind', SpeciesName::KIND_VERNACULAR)->where('language', 'rus')->orderBy('name')->pluck('name'),
            'synonyms' => $species->names()->where('kind', SpeciesName::KIND_SYNONYM)->orderBy('name')->pluck('name'),
            'recentObservations' => $species->observations()
                ->orderByRaw('year DESC NULLS LAST, month DESC NULLS LAST, event_date DESC NULLS LAST')
                ->limit(8)
                ->get(),
        ]);
    }

    /**
     * Русский алфавитный порядок. Системная сортировка PostgreSQL зависит от ОС
     * (на macOS она путает кириллицу), поэтому, если доступна коллация ICU, используем её.
     */
    private function russianCollation(): string
    {
        $available = Cache::rememberForever('pg-collation-ru-icu', fn () => DB::table('pg_collation')->where('collname', 'ru-RU-x-icu')->exists());

        return $available ? ' COLLATE "ru-RU-x-icu"' : '';
    }

    public function toggleFavorite(Species $species): RedirectResponse
    {
        $species->update(['is_favorite' => ! $species->is_favorite]);

        return back()->with('success', $species->is_favorite
            ? 'Вид добавлен в избранное.'
            : 'Вид убран из избранного.');
    }

    /**
     * Запросить в GBIF (и Wikidata) названия и фотографию вида — по кнопке на странице вида.
     */
    public function refreshNames(Species $species, VernacularNameUpdater $updater, SpeciesImageFinder $images): RedirectResponse
    {
        if (! $updater->update($species)) {
            return back()->with('error', 'Не удалось получить названия: GBIF сейчас недоступен. Попробуйте позже.');
        }

        $imageUpdated = $images->update($species);

        $message = $species->common_name
            ? 'Названия обновлены по данным GBIF и Wikidata.'
            : 'В GBIF и Wikidata нет русского или английского названия для этого вида.';

        if (! $imageUpdated) {
            $message .= ' Фотографию проверить не удалось — GBIF не ответил.';
        } elseif (! $species->has_image) {
            $message .= ' Подходящей фотографии с открытой лицензией не найдено.';
        }

        return back()->with('success', $message);
    }
}
