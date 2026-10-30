<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Начальные данные не создаются намеренно: приложение работает
     * только с реальными наблюдениями, загруженными из GBIF через
     * страницу «Импорт». Вымышленные данные есть лишь в фабриках для тестов.
     */
    public function run(): void
    {
        //
    }
}
