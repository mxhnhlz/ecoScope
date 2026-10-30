<?php

namespace App\Services;

use App\Models\ImportBatch;
use App\Models\Observation;
use App\Models\Species;
use App\Services\Gbif\GbifClient;
use App\Services\Gbif\GbifException;
use App\Services\Gbif\OccurrenceMapper;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Импорт наблюдений из GBIF в базу данных.
 *
 * Порядок работы: создать запись об импорте → постранично получить данные →
 * отбросить дубликаты и неполные записи → сохранить новые → записать итог.
 */
class ImportService
{
    /** Виды, впервые добавленные в ходе текущего импорта. */
    private array $newSpecies = [];

    public function __construct(
        private GbifClient $client,
        private OccurrenceMapper $mapper,
        private VernacularNameUpdater $nameUpdater,
        private SpeciesImageFinder $imageFinder,
        private TaxonSearchService $taxa,
    ) {}

    /**
     * @param  array  $parameters  проверенные параметры формы импорта
     */
    public function import(array $parameters): ImportBatch
    {
        $this->newSpecies = [];

        $batch = ImportBatch::create([
            'status' => ImportBatch::STATUS_RUNNING,
            'parameters' => $parameters,
            'started_at' => now(),
        ]);

        try {
            $parameters = $this->resolveTaxon($batch, $parameters);
            $this->fetchAndStore($batch, $parameters);
            $batch->status = ImportBatch::STATUS_COMPLETED;
        } catch (ImportRejected|GbifException $exception) {
            $batch->status = ImportBatch::STATUS_FAILED;
            $batch->error_message = $exception->getMessage();
        } catch (Throwable $exception) {
            report($exception);
            $batch->status = ImportBatch::STATUS_FAILED;
            $batch->error_message = 'Внутренняя ошибка при сохранении данных. Подробности записаны в журнал приложения.';
        }

        $batch->finished_at = now();
        $batch->save();

        $this->enrichSpecies($parameters['taxon_key'] ?? null);

        return $batch;
    }

    /**
     * Если пользователь выбрал таксон из поиска, проверяем его через Species API:
     * существует ли он и является ли видом. Для синонима берём принятый вид.
     * Ключ и названия таксона записываются в историю импорта.
     */
    private function resolveTaxon(ImportBatch $batch, array $parameters): array
    {
        if (empty($parameters['taxon_key'])) {
            return $parameters;
        }

        ['taxon' => $taxon, 'error' => $error] = $this->taxa->resolve((int) $parameters['taxon_key']);

        if ($taxon === null) {
            throw new ImportRejected($error);
        }

        $parameters['taxon_key'] = $taxon['acceptedKey'];
        $parameters['taxon_name'] = $taxon['canonicalName'];

        if ($taxon['russianName']) {
            $parameters['taxon_name_ru'] = $taxon['russianName'];
        }

        $batch->update(['parameters' => $parameters]);

        return $parameters;
    }

    private function fetchAndStore(ImportBatch $batch, array $parameters): void
    {
        $config = config('ecoscope.gbif');
        $limit = min((int) $parameters['limit'], $config['max_records']);
        $query = $this->buildGbifQuery($parameters);

        while ($batch->fetched_count < $limit) {
            $pageSize = min($config['page_size'], $limit - $batch->fetched_count);
            $page = $this->client->searchOccurrences($query, $pageSize, $batch->fetched_count);

            $records = is_array($page['results'] ?? null) ? $page['results'] : [];

            $batch->total_found = (int) ($page['count'] ?? 0);
            $batch->fetched_count += count($records);

            $this->storePage($batch, $records);

            // Сохраняем счётчики после каждой страницы: если следующая страница
            // не загрузится, в истории останутся верные числа.
            $batch->save();

            if ($records === [] || ($page['endOfRecords'] ?? true)) {
                break;
            }
        }
    }

    /**
     * Переводит параметры формы в параметры запроса GBIF.
     */
    private function buildGbifQuery(array $parameters): array
    {
        // Только записи о присутствии вида (в GBIF бывают и записи об отсутствии).
        $query = ['occurrenceStatus' => 'PRESENT'];

        if (! empty($parameters['country'])) {
            $query['country'] = $parameters['country'];
        }

        // Ключ таксона надёжнее названия: он однозначен и включает подвиды и синонимы.
        if (! empty($parameters['taxon_key'])) {
            $query['taxonKey'] = $parameters['taxon_key'];
        } elseif (! empty($parameters['scientific_name'])) {
            $query['scientificName'] = $parameters['scientific_name'];
        }

        if (! empty($parameters['date_from']) || ! empty($parameters['date_to'])) {
            // Диапазон дат в GBIF записывается через запятую, «*» — открытая граница.
            $query['eventDate'] = ($parameters['date_from'] ?? '*').','.($parameters['date_to'] ?? '*');
        }

        if (! empty($parameters['only_with_coordinates'])) {
            $query['hasCoordinate'] = 'true';
        }

        return $query;
    }

    private function storePage(ImportBatch $batch, array $records): void
    {
        // 1. Преобразуем записи. Ключ массива — идентификатор GBIF,
        //    поэтому повторы внутри одной страницы отсеиваются сами.
        $mapped = [];

        foreach ($records as $record) {
            $row = is_array($record) ? $this->mapper->map($record) : null;

            if ($row === null) {
                $batch->invalid_count++;
            } elseif (isset($mapped[$row['observation']['gbif_key']])) {
                $batch->duplicate_count++;
            } else {
                $mapped[$row['observation']['gbif_key']] = $row;
            }
        }

        if ($mapped === []) {
            return;
        }

        // 2. Убираем записи, которые уже есть в базе.
        $existingKeys = Observation::whereIn('gbif_key', array_keys($mapped))->pluck('gbif_key')->all();
        $newRows = array_diff_key($mapped, array_flip($existingKeys));

        $batch->duplicate_count += count($mapped) - count($newRows);

        if ($newRows === []) {
            return;
        }

        // 3. Сохраняем виды и наблюдения одной транзакцией:
        //    страница либо сохранится целиком, либо не сохранится вовсе.
        DB::transaction(function () use ($batch, $newRows) {
            $speciesIds = $this->resolveSpeciesIds(array_column($newRows, 'species'));
            $now = now();

            $observations = [];

            foreach ($newRows as $row) {
                $observations[] = $row['observation'] + [
                    'species_id' => $speciesIds[$row['species']['gbif_taxon_key']],
                    'import_batch_id' => $batch->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            Observation::insert($observations);
        });

        $batch->added_count += count($newRows);
    }

    /**
     * Находит виды в справочнике или создаёт недостающие.
     * Возвращает массив [ключ таксона GBIF => id в нашей таблице species].
     */
    private function resolveSpeciesIds(array $speciesRows): array
    {
        $byTaxonKey = array_column($speciesRows, null, 'gbif_taxon_key');

        $ids = Species::whereIn('gbif_taxon_key', array_keys($byTaxonKey))
            ->pluck('id', 'gbif_taxon_key')
            ->all();

        foreach ($byTaxonKey as $taxonKey => $attributes) {
            if (! isset($ids[$taxonKey])) {
                $species = Species::create($attributes);
                $ids[$taxonKey] = $species->id;
                $this->newSpecies[] = $species;
            }
        }

        return $ids;
    }

    /**
     * Для выбранного вида и новых видов запрашиваем названия и фото, если их
     * ещё не проверяли. Число запросов ограничено, а сбой здесь не отменяет
     * уже выполненный импорт.
     */
    private function enrichSpecies(?int $taxonKey): void
    {
        $species = $this->newSpecies;

        if ($taxonKey !== null && ($target = Species::firstWhere('gbif_taxon_key', $taxonKey))) {
            array_unshift($species, $target);
        }

        $species = collect($species)->unique('id')->take(config('ecoscope.gbif.max_name_lookups'));

        foreach ($species as $item) {
            if (! $item->names_checked_at && ! $this->nameUpdater->update($item)) {
                break;
            }

            if (! $item->image_checked_at && ! $this->imageFinder->update($item)) {
                break;
            }
        }
    }
}
