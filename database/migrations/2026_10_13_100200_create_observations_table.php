<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Наблюдения (записи GBIF occurrence). Почти все поля необязательны:
        // в исходных данных часто нет координат, даты или места.
        Schema::create('observations', function (Blueprint $table) {
            $table->id();

            // Идентификатор записи в GBIF — защита от повторного сохранения.
            $table->unsignedBigInteger('gbif_key')->unique();

            $table->foreignId('species_id')->constrained('species')->cascadeOnDelete();
            $table->foreignId('import_batch_id')->nullable()->constrained('import_batches')->nullOnDelete();

            // Дата: полная дата бывает не всегда, поэтому год и месяц хранятся отдельно.
            $table->date('event_date')->nullable()->index();
            $table->unsignedSmallInteger('year')->nullable();
            $table->unsignedTinyInteger('month')->nullable();

            // Место.
            $table->char('country_code', 2)->nullable()->index();
            $table->string('state_province')->nullable();
            $table->string('locality', 500)->nullable();
            $table->decimal('latitude', 8, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->unsignedInteger('coordinate_uncertainty_m')->nullable();

            // Сведения о записи.
            $table->string('basis_of_record', 40)->nullable()->index();
            $table->unsignedInteger('individual_count')->nullable();
            $table->string('recorded_by')->nullable();

            // Источник и лицензия — нужны для корректной атрибуции данных.
            $table->uuid('dataset_key')->nullable();
            $table->string('dataset_name')->nullable();
            $table->string('institution_code')->nullable();
            $table->string('rights_holder')->nullable();
            $table->string('license')->nullable();
            $table->string('source_url', 500)->nullable();

            $table->boolean('is_favorite')->default(false);
            $table->timestamps();

            // PostgreSQL не создаёт индексы для внешних ключей автоматически.
            $table->index('species_id');
            $table->index('import_batch_id');
            $table->index(['year', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('observations');
    }
};
