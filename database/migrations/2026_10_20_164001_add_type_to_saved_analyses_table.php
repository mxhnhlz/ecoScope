<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Вид анализа (обзор, сравнение, динамика и т. д.). Уже сохранённые
        // наборы фильтров относятся к обзору — значение по умолчанию.
        Schema::table('saved_analyses', function (Blueprint $table) {
            $table->string('type', 20)->default('overview')->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('saved_analyses', function (Blueprint $table) {
            $table->dropColumn('type');
        });
    }
};
