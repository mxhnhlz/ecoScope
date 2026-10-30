<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Все известные названия вида: народные названия на разных языках
        // и научные синонимы. Основные названия по-прежнему лежат в species,
        // а здесь хранятся варианты для поиска и справки.
        Schema::create('species_names', function (Blueprint $table) {
            $table->id();
            $table->foreignId('species_id')->constrained('species')->cascadeOnDelete();
            $table->string('name');
            // Код языка ISO 639-2 (rus, eng); у научных синонимов — NULL.
            $table->string('language', 3)->nullable();
            // vernacular — народное название, synonym — научный синоним.
            $table->string('kind', 20);
            // gbif или wikidata.
            $table->string('source', 20);
            $table->timestamps();

            $table->unique(['species_id', 'kind', 'name']);
            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('species_names');
    }
};
