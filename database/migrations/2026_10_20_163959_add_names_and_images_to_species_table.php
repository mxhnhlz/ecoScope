<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Только новые необязательные столбцы: существующие строки не меняются.
        Schema::table('species', function (Blueprint $table) {
            // Откуда взято русское название: wikidata или gbif.
            $table->string('vernacular_name_ru_source', 20)->nullable()->after('vernacular_name_ru');

            // Фотография вида и сведения, которых требует лицензия.
            $table->string('image_url', 1000)->nullable();
            $table->string('image_thumbnail_url', 1000)->nullable();
            $table->string('image_license')->nullable();
            $table->string('image_creator')->nullable();
            $table->string('image_rights_holder')->nullable();
            $table->string('image_source_url', 1000)->nullable();
            $table->unsignedBigInteger('image_occurrence_key')->nullable();
            $table->timestamp('image_checked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('species', function (Blueprint $table) {
            $table->dropColumn([
                'vernacular_name_ru_source',
                'image_url', 'image_thumbnail_url', 'image_license', 'image_creator',
                'image_rights_holder', 'image_source_url', 'image_occurrence_key', 'image_checked_at',
            ]);
        });
    }
};
