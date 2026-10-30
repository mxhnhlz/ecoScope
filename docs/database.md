# Структура базы данных

СУБД — PostgreSQL. Структура создаётся миграциями из `database/migrations/`.

## Схема связей (ER-диаграмма)

```mermaid
erDiagram
    SPECIES ||--o{ OBSERVATIONS : "имеет"
    SPECIES ||--o{ SPECIES_NAMES : "называется"
    IMPORT_BATCHES ||--o{ OBSERVATIONS : "загрузил"

    SPECIES {
        bigint id PK
        bigint gbif_taxon_key UK "ключ таксона в GBIF"
        string scientific_name
        string vernacular_name "английское название"
        string vernacular_name_ru "русское название"
        string vernacular_name_ru_source "wikidata или gbif"
        timestamp names_checked_at
        string image_url "фото: исходный файл"
        string image_thumbnail_url "фото: копия в кэше GBIF"
        string image_license
        string image_creator
        string image_rights_holder
        string image_source_url
        bigint image_occurrence_key "запись GBIF с фото"
        timestamp image_checked_at
        string taxon_rank
        string kingdom
        string phylum
        string class_name
        string order_name
        string family
        string genus
        string iucn_category
        boolean is_favorite
    }

    SPECIES_NAMES {
        bigint id PK
        bigint species_id FK
        string name
        string language "rus, eng; NULL у синонимов"
        string kind "vernacular или synonym"
        string source "gbif или wikidata"
    }

    OBSERVATIONS {
        bigint id PK
        bigint gbif_key UK "идентификатор записи GBIF"
        bigint species_id FK
        bigint import_batch_id FK "может быть NULL"
        date event_date
        smallint year
        smallint month
        char country_code
        string state_province
        string locality
        decimal latitude
        decimal longitude
        int coordinate_uncertainty_m
        string basis_of_record
        int individual_count
        string recorded_by
        uuid dataset_key
        string dataset_name
        string institution_code
        string rights_holder
        string license
        string source_url
        boolean is_favorite
    }

    IMPORT_BATCHES {
        bigint id PK
        string status "running, completed, failed"
        json parameters
        int total_found
        int fetched_count
        int added_count
        int duplicate_count
        int invalid_count
        text error_message
        timestamp started_at
        timestamp finished_at
    }

    SAVED_ANALYSES {
        bigint id PK
        string name
        json filters
    }
```

## Таблицы

### `species` — виды (таксоны)

Справочник: одна строка на таксон GBIF. Систематика хранится здесь, а не в каждом наблюдении,
поэтому данные не дублируются. Если запись GBIF определена только до рода или семейства,
сохраняется этот таксон, а его уровень указан в `taxon_rank`.

- `gbif_taxon_key` — **уникальный** ключ таксона в GBIF; по нему импорт находит уже известный вид.
- `vernacular_name_ru`, `vernacular_name` — русское и английское названия; могут быть пустыми.
- `vernacular_name_ru_source` — откуда взято русское название (`wikidata` или `gbif`).
- `names_checked_at` — когда названия запрашивались в GBIF и Wikidata.
- `image_*` — выбранная фотография вида и сведения, нужные по лицензии (автор, правообладатель,
  лицензия, ссылка на источник, ключ записи GBIF); `image_checked_at` — когда фото искали
  (пустое `image_url` при заполненной дате — подходящего фото нет).
- `is_favorite` — отметка «избранное».

### `species_names` — дополнительные названия вида

Народные названия на разных языках и научные синонимы — отдельно от основных названий,
чтобы русское, научное название и синонимы не смешивались в одном поле. Используются в поиске
и автодополнении. Уникальность — `(species_id, kind, name)`.

### `observations` — наблюдения

Одна строка — одна запись GBIF (occurrence).

- `gbif_key` — **уникальный** внешний идентификатор записи GBIF. Уникальный индекс гарантирует,
  что запись не будет сохранена дважды, даже при ошибке в коде.
- `species_id` — внешний ключ на `species` (`ON DELETE CASCADE`).
- `import_batch_id` — каким импортом запись добавлена (`ON DELETE SET NULL`).
- `event_date`, `year`, `month` — дата события. В GBIF полная дата есть не всегда, поэтому год
  и месяц хранятся отдельно: это позволяет строить графики по годам и месяцам простым `GROUP BY`.
- `latitude`, `longitude` — координаты; сохраняются только парой и только в допустимых пределах.
- `dataset_key`, `dataset_name`, `rights_holder`, `license`, `source_url` — сведения для атрибуции.
- Почти все поля допускают `NULL`, потому что в исходных данных они необязательны.

### `import_batches` — история импортов

Одна строка — один запуск импорта: параметры запроса (JSON), статус, счётчики найденных,
полученных, добавленных, повторных и неполных записей, текст ошибки, время начала и окончания.

### `saved_analyses` — сохранённые отчёты

Название, вид анализа (`type`: `overview`, `compare`, `trends`, `geography`, `quality`) и все его
параметры (JSON: виды, страна, годы, периоды, сравниваемые страны). Хранятся параметры, а не
результат, поэтому открытый анализ воспроизводится по актуальным данным.

### Служебные таблицы Laravel

`users`, `sessions`, `cache`, `jobs` и связанные с ними создаются стандартными миграциями Laravel.
Приложение использует `sessions` (сообщения между запросами, защита CSRF) и `cache`
(ограничение частоты импорта).

## Индексы

| Таблица | Индекс | Зачем |
|---|---|---|
| `species` | уникальный `gbif_taxon_key` | поиск вида при импорте, защита от дубликатов |
| `species` | `scientific_name` | сортировка по названию |
| `species` | `class_name` | фильтр и группировка по классу |
| `observations` | уникальный `gbif_key` | защита от повторного сохранения, проверка дубликатов |
| `observations` | `species_id` | связь с видом, подсчёт наблюдений вида |
| `observations` | `import_batch_id` | связь с импортом |
| `observations` | `event_date` | фильтр по диапазону дат, сортировка |
| `observations` | `(year, month)` | графики по годам и месяцам |
| `observations` | `country_code` | фильтр и группировка по стране |
| `observations` | `basis_of_record` | фильтр по основанию записи |
| `import_batches` | `status` | поиск последнего успешного импорта |

## Нормализация

- Сведения о виде вынесены в `species` и связаны с наблюдениями внешним ключом (связь «один ко многим»).
- Названия стран не хранятся: по коду ISO их возвращает стандартное расширение PHP `intl`
  (класс `App\Support\Countries`).
- Название набора данных хранится в наблюдении вместе с его ключом: наборов данных немного,
  отдельная таблица усложнила бы импорт без заметной пользы для учебного проекта.
