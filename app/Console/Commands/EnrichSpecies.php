<?php

namespace App\Console\Commands;

use App\Models\Species;
use App\Services\SpeciesImageFinder;
use App\Services\VernacularNameUpdater;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ecoscope:enrich-species {--limit=50 : Сколько видов обработать за запуск} {--force : Проверить заново и уже проверенные виды}')]
#[Description('Загрузить названия (GBIF, Wikidata) и фотографии (GBIF) для видов, у которых они ещё не проверялись')]
class EnrichSpecies extends Command
{
    public function handle(VernacularNameUpdater $names, SpeciesImageFinder $images): int
    {
        $species = Species::query()
            ->when(! $this->option('force'), fn ($query) => $query->where(
                fn ($inner) => $inner->whereNull('names_checked_at')->orWhereNull('image_checked_at')->orWhereDoesntHave('names'),
            ))
            ->withCount('observations')
            ->orderByDesc('observations_count')
            ->limit(max(1, (int) $this->option('limit')))
            ->get();

        if ($species->isEmpty()) {
            $this->info('Все виды уже проверены.');

            return self::SUCCESS;
        }

        $bar = $this->output->createProgressBar($species->count());
        $failed = 0;
        $failuresInRow = 0;

        foreach ($species as $item) {
            // Временный сбой GBIF по одному виду не останавливает остальные;
            // три сбоя подряд означают, что сервис недоступен.
            if ($names->update($item) && $images->update($item)) {
                $failuresInRow = 0;
            } else {
                $failed++;

                if (++$failuresInRow >= 3) {
                    $bar->finish();
                    $this->newLine();
                    $this->error('GBIF не отвечает. Повторите команду позже — уже обработанные виды сохранены.');

                    return self::FAILURE;
                }
            }

            $bar->advance();
            // Небольшая пауза, чтобы не создавать лишнюю нагрузку на открытые API.
            usleep(200_000);
        }

        $bar->finish();
        $this->newLine();
        $this->info('Обработано видов: '.($species->count() - $failed).'.');

        if ($failed > 0) {
            $this->warn("Не удалось обработать: {$failed}. Запустите команду ещё раз — они будут проверены повторно.");
        }

        return self::SUCCESS;
    }
}
