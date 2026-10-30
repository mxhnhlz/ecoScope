<?php

// Настройки приложения EcoScope. Значения, которые могут отличаться
// на разных компьютерах, берутся из файла .env.

return [

    'gbif' => [
        'base_url' => env('GBIF_BASE_URL', 'https://api.gbif.org/v1'),

        // Сколько секунд ждать ответа и установки соединения.
        'timeout' => (int) env('GBIF_TIMEOUT', 20),
        'connect_timeout' => 5,

        // GBIF отдаёт не более 300 записей за один запрос.
        'page_size' => 300,

        // Верхняя граница количества записей за один импорт.
        'max_records' => (int) env('GBIF_MAX_RECORDS', 1500),

        // Для скольких новых видов за один импорт запрашивать названия и фото.
        'max_name_lookups' => 25,

        // Основная таксономия GBIF (GBIF Backbone Taxonomy).
        'backbone_dataset_key' => 'd7dddbf4-2cf0-4f39-9b2a-bb099caae36c',

        // Результатов поиска таксонов на одной странице.
        'search_page_size' => 20,

        // Сколько минут хранить ответы поиска таксонов, чтобы не повторять запросы.
        'search_cache_minutes' => 60,

        // Сколько записей с фото просматривать при выборе фотографии вида.
        'image_candidates' => 10,

        'user_agent' => 'EcoScope/1.0 (university study project)',
    ],

    // Wikidata — дополнительный источник русских названий. Связь с GBIF
    // однозначная: по свойству P846 «идентификатор таксона GBIF».
    'wikidata' => [
        'enabled' => (bool) env('WIKIDATA_ENABLED', true),
        'base_url' => env('WIKIDATA_BASE_URL', 'https://www.wikidata.org/w/api.php'),
        'timeout' => 10,
    ],

    // Строк на странице в каталогах.
    'per_page' => 25,

    // Карточек на странице каталога видов.
    'species_per_page' => 24,

    // Сколько видов можно сравнивать одновременно.
    'compare_limit' => 5,

    // Ограничения, чтобы карта и экспорт не перегружали браузер и сервер.
    'map_point_limit' => 2000,
    'export_row_limit' => 50000,

];
