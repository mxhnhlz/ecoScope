<?php

namespace App\Http\Controllers;

use App\Http\Requests\ImportRequest;
use App\Models\ImportBatch;
use App\Models\Species;
use App\Services\Gbif\GbifException;
use App\Services\ImportService;
use App\Services\TaxonSearchService;
use App\Support\Countries;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class ImportController extends Controller
{
    /**
     * Страница импорта. Шаг 1 — поиск таксона (параметр q), шаг 2 — выбранный
     * таксон (параметр taxon) и параметры импорта. GBIF запрашивается только
     * когда пользователь ввёл запрос или выбрал вид; ответы кэшируются.
     */
    public function index(Request $request, TaxonSearchService $taxa): View
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'min:2', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'taxon' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
        ], [
            'q.min' => 'Введите не менее 2 символов названия.',
            'q.max' => 'Запрос не должен быть длиннее 100 символов.',
            'page.*' => 'Неверный номер страницы результатов.',
            'taxon.*' => 'Ключ таксона GBIF указан неверно.',
        ]);

        $query = isset($validated['q']) ? trim(preg_replace('/\s+/u', ' ', $validated['q'])) : null;
        $search = null;
        $selected = null;
        $searchError = null;
        $selectError = null;

        if (($query || isset($validated['taxon'])) && ! $this->withinRateLimit($request)) {
            $searchError = 'Слишком много запросов к GBIF подряд. Подождите минуту и повторите поиск.';
        } else {
            if ($query) {
                try {
                    $search = $taxa->search($query, (int) ($validated['page'] ?? 1));
                } catch (GbifException $exception) {
                    $searchError = $exception->getMessage();
                }
            }

            if (isset($validated['taxon'])) {
                try {
                    ['taxon' => $selected, 'error' => $selectError] = $taxa->resolve((int) $validated['taxon']);
                } catch (GbifException $exception) {
                    $selectError = $exception->getMessage();
                }
            }
        }

        $result = session('import_batch_id') ? ImportBatch::find(session('import_batch_id')) : null;

        return view('import.index', [
            'batches' => ImportBatch::latest('id')->paginate(10),
            'countries' => Countries::all(),
            'maxRecords' => config('ecoscope.gbif.max_records'),
            'query' => $query,
            'search' => $search,
            'searchError' => $searchError,
            'selected' => $selected,
            'selectError' => $selectError,
            // Итог только что завершённого импорта (передаётся через сессию один раз).
            'result' => $result,
            'resultSpecies' => isset($result?->parameters['taxon_key'])
                ? Species::withCount('observations')->firstWhere('gbif_taxon_key', $result->parameters['taxon_key'])
                : null,
        ]);
    }

    public function store(ImportRequest $request, ImportService $importService): RedirectResponse
    {
        // Импорт выполняется в рамках запроса; несколько страниц GBIF
        // могут загружаться дольше стандартных 30 секунд.
        set_time_limit(300);

        $batch = $importService->import($request->parameters());

        return redirect()
            ->route('import.index')
            ->with('import_batch_id', $batch->id);
    }

    /**
     * Не больше 30 поисковых обращений к GBIF в минуту с одного адреса
     * (повторы из кэша тоже считаются — так проще и надёжнее).
     */
    private function withinRateLimit(Request $request): bool
    {
        return RateLimiter::attempt('gbif-search:'.$request->ip(), 30, fn () => true, 60) !== false;
    }
}
