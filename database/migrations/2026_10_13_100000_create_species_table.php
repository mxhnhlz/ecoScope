<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Справочник видов (таксонов). Одна строка на таксон GBIF,
        // чтобы не повторять систематику в каждом наблюдении.
        Schema::create('species', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('gbif_taxon_key')->unique();
            $table->string('scientific_name')->index();
            $table->string('vernacular_name')->nullable();
            $table->string('vernacular_name_ru')->nullable();
            $table->timestamp('names_checked_at')->nullable();
            $table->string('taxon_rank', 30)->nullable();
            $table->string('kingdom')->nullable();
            $table->string('phylum')->nullable();
            $table->string('class_name')->nullable()->index();
            $table->string('order_name')->nullable();
            $table->string('family')->nullable();
            $table->string('genus')->nullable();
            $table->string('iucn_category', 10)->nullable();
            $table->boolean('is_favorite')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('species');
    }
};
