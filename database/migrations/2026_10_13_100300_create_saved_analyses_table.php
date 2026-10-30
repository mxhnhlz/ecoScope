<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Сохранённые наборы фильтров для страницы аналитики.
        Schema::create('saved_analyses', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->json('filters');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_analyses');
    }
};
