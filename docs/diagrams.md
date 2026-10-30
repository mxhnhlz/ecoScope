# Диаграммы

Диаграммы записаны текстом, чтобы их можно было хранить в репозитории и редактировать.

- Блоки `mermaid` отображаются во многих системах (GitHub, GitLab, PhpStorm с плагином Mermaid)
  и на сайте <https://mermaid.live>.
- Блок `plantuml` можно открыть на <https://www.plantuml.com/plantuml> или в PhpStorm
  с плагином PlantUML.

ER-диаграмма базы данных находится в [database.md](database.md).

## 1. Use Case Diagram (диаграмма вариантов использования)

```plantuml
@startuml
left to right direction
skinparam packageStyle rectangle

actor "Пользователь" as User
actor "API GBIF" as GBIF <<внешняя система>>
actor "OpenStreetMap" as OSM <<внешняя система>>

rectangle "EcoScope" {
  usecase "Просмотреть панель\nпоказателей" as UC1
  usecase "Импортировать наблюдения" as UC2
  usecase "Просмотреть историю\nимпортов" as UC3
  usecase "Найти и отфильтровать\nнаблюдения" as UC4
  usecase "Открыть подробности\nнаблюдения" as UC5
  usecase "Экспортировать\nнаблюдения в CSV" as UC6
  usecase "Просмотреть каталог видов" as UC7
  usecase "Обновить названия вида" as UC8
  usecase "Анализировать статистику" as UC9
  usecase "Сохранить параметры\nанализа" as UC10
  usecase "Просмотреть наблюдения\nна карте" as UC11
  usecase "Отметить избранное" as UC12
  usecase "Проверить параметры" as UC13
  usecase "Отсеять дубликаты" as UC14
}

User --> UC1
User --> UC2
User --> UC3
User --> UC4
User --> UC5
User --> UC6
User --> UC7
User --> UC8
User --> UC9
User --> UC10
User --> UC11
User --> UC12

UC2 ..> UC13 : <<include>>
UC2 ..> UC14 : <<include>>
UC6 ..> UC4 : <<extend>>
UC10 ..> UC9 : <<extend>>

UC2 --> GBIF
UC8 --> GBIF
UC11 --> OSM
@enduml
```

## 2. UML Class Diagram (диаграмма классов)

```mermaid
classDiagram
    direction LR

    class Species {
        +int gbif_taxon_key
        +string scientific_name
        +string vernacular_name_ru
        +string class_name
        +bool is_favorite
        +observations()
        +scopeSearch(term)
        +getCommonNameAttribute()
    }

    class Observation {
        +int gbif_key
        +date event_date
        +int year
        +int month
        +string country_code
        +float latitude
        +float longitude
        +string license
        +bool is_favorite
        +species()
        +importBatch()
        +scopeFilter(filters)
        +hasCoordinates() bool
    }

    class ImportBatch {
        +string status
        +array parameters
        +int total_found
        +int fetched_count
        +int added_count
        +int duplicate_count
        +int invalid_count
        +string error_message
        +observations()
    }

    class SavedAnalysis {
        +string name
        +array filters
    }

    class GbifClient {
        +searchOccurrences(filters, limit, offset) array
        +vernacularNames(taxonKey) array
    }

    class OccurrenceMapper {
        +map(record) array
    }

    class ImportService {
        +import(parameters) ImportBatch
        -fetchAndStore(batch, parameters)
        -storePage(batch, records)
        -resolveSpeciesIds(rows) array
    }

    class VernacularNameUpdater {
        +update(species) bool
    }

    class AnalyticsService {
        +report(filters) array
        +summary(filters) array
        +observationsByYear(filters) array
        +observationsByMonth(filters) array
        +topSpecies(filters, limit) array
        +byCountry(filters, limit) array
        +byTaxonClass(filters, limit) array
        +dataQuality(filters) array
    }

    class ImportRequest {
        +rules() array
        +parameters() array
    }

    class ObservationFilterRequest {
        +rules() array
        +filters() array
    }

    class ImportController {
        +index()
        +store(request, service)
    }

    class ObservationController {
        +index(request)
        +show(observation)
        +export(request)
        +toggleFavorite(observation)
    }

    class AnalyticsController {
        +index(request)
        +data(request)
        +save(request)
        +destroy(savedAnalysis)
    }

    class GbifException

    Species "1" --> "0..*" Observation : содержит
    ImportBatch "0..1" --> "0..*" Observation : загрузил

    ImportController ..> ImportRequest : проверяет
    ImportController ..> ImportService : вызывает
    ImportService ..> GbifClient
    ImportService ..> OccurrenceMapper
    ImportService ..> VernacularNameUpdater
    ImportService ..> ImportBatch : создаёт
    ImportService ..> Observation : сохраняет
    ImportService ..> Species : сохраняет
    VernacularNameUpdater ..> GbifClient
    GbifClient ..> GbifException : выбрасывает

    ObservationController ..> ObservationFilterRequest
    ObservationController ..> Observation
    AnalyticsController ..> ObservationFilterRequest
    AnalyticsController ..> AnalyticsService
    AnalyticsController ..> SavedAnalysis
    AnalyticsService ..> Observation : запросы
```

На диаграмме показаны основные классы. `DashboardController`, `SpeciesController`,
`MapController` и `FavoriteController` устроены так же, как показанные контроллеры.

## 3. Sequence Diagram (импорт данных)

```mermaid
sequenceDiagram
    actor U as Пользователь
    participant C as ImportController
    participant R as ImportRequest
    participant S as ImportService
    participant G as GbifClient
    participant API as API GBIF
    participant M as OccurrenceMapper
    participant DB as PostgreSQL

    U->>C: POST /import (параметры формы)
    C->>R: проверить параметры
    alt параметры неверны
        R-->>U: возврат к форме с сообщениями об ошибках
    else параметры верны
        C->>S: import(parameters)
        S->>DB: создать import_batches (status = running)

        loop пока получено меньше лимита и есть записи
            S->>G: searchOccurrences(filters, limit, offset)
            G->>API: GET /occurrence/search
            alt ошибка или тайм-аут
                API--xG: HTTP 5xx / нет ответа
                G-->>S: GbifException
                S->>DB: status = failed, текст ошибки
            else успешный ответ
                API-->>G: JSON (count, results)
                G-->>S: страница записей
                loop каждая запись
                    S->>M: map(record)
                    M-->>S: данные вида и наблюдения или null
                end
                S->>DB: какие gbif_key уже есть?
                DB-->>S: существующие ключи
                S->>DB: транзакция: новые species и observations
                S->>DB: обновить счётчики импорта
            end
        end

        S->>DB: status = completed, finished_at
        opt появились новые виды
            S->>G: vernacularNames(taxonKey)
            G->>API: GET /species/{key}/vernacularNames
            API-->>G: названия
            S->>DB: сохранить русское и английское названия
        end
        S-->>C: ImportBatch
        C-->>U: перенаправление на /import с итогом
    end
```

## 4. DFD (диаграмма потоков данных)

### Контекстная диаграмма (уровень 0)

```mermaid
flowchart LR
    U[Пользователь]
    G[API GBIF]
    O[OpenStreetMap]
    S((EcoScope))

    U -- "параметры импорта, фильтры, название отчёта" --> S
    S -- "таблицы, графики, карта, CSV, сообщения" --> U
    S -- "запрос поиска наблюдений и названий" --> G
    G -- "записи наблюдений, названия видов" --> S
    O -- "плитки карты" --> U
```

### Диаграмма уровня 1

```mermaid
flowchart TB
    U[Пользователь]
    G[API GBIF]

    P1((1. Импорт данных))
    P2((2. Просмотр каталогов))
    P3((3. Расчёт статистики))
    P4((4. Отображение карты))
    P5((5. Экспорт CSV))
    P6((6. Управление отчётами и избранным))

    D1[(D1 observations)]
    D2[(D2 species)]
    D3[(D3 import_batches)]
    D4[(D4 saved_analyses)]

    U -- "параметры импорта" --> P1
    P1 -- "запрос" --> G
    G -- "записи GBIF" --> P1
    P1 -- "новые наблюдения" --> D1
    P1 -- "новые виды, названия" --> D2
    P1 -- "статус и счётчики" --> D3
    P1 -- "итог импорта" --> U

    U -- "поиск, фильтры, сортировка" --> P2
    D1 --> P2
    D2 --> P2
    D3 -- "история импортов" --> P2
    P2 -- "таблицы и подробности" --> U

    U -- "фильтры анализа" --> P3
    D1 --> P3
    D2 --> P3
    P3 -- "показатели и графики" --> U

    U -- "фильтры карты" --> P4
    D1 -- "координаты" --> P4
    P4 -- "точки на карте" --> U

    U -- "фильтры" --> P5
    D1 --> P5
    D2 --> P5
    P5 -- "файл CSV" --> U

    U -- "название отчёта, отметка избранного" --> P6
    P6 -- "параметры анализа" --> D4
    D4 -- "сохранённые фильтры" --> P3
    P6 -- "признак избранного" --> D1
    P6 -- "признак избранного" --> D2
```

## 5. IDEF0 (SADT)

### Контекстная диаграмма A-0 «Анализировать наблюдения за биоразнообразием»

| Элемент | Содержание |
|---|---|
| Вход (слева) | записи о наблюдениях из GBIF; параметры и фильтры пользователя |
| Управление (сверху) | условия использования и лицензии GBIF; правила проверки данных; ограничения на объём импорта, карты и экспорта |
| Механизм (снизу) | пользователь; веб-приложение (Laravel); СУБД PostgreSQL; API GBIF |
| Выход (справа) | сохранённые наблюдения; статистика и графики; карта; файл CSV; история импортов |

### Декомпозиция A0

```mermaid
flowchart LR
    I1[/"Записи GBIF"/]
    I2[/"Параметры и фильтры пользователя"/]

    A1["A1. Импортировать и проверить данные"]
    A2["A2. Хранить данные"]
    A3["A3. Рассчитать статистику"]
    A4["A4. Представить результаты"]

    O1[/"История импортов"/]
    O2[/"Графики, таблицы, карта, CSV"/]

    I1 --> A1
    I2 --> A1
    A1 -- "проверенные наблюдения и виды" --> A2
    A1 --> O1
    A2 -- "сохранённые наблюдения" --> A3
    I2 --> A3
    A3 -- "показатели" --> A4
    A2 -- "записи" --> A4
    I2 --> A4
    A4 --> O2
```

| Блок | Управление | Механизм |
|---|---|---|
| A1 | правила проверки (`ImportRequest`, `OccurrenceMapper`), лимит записей, условия GBIF | `ImportService`, `GbifClient`, API GBIF |
| A2 | структура базы данных, уникальные ограничения | PostgreSQL, модели Eloquent |
| A3 | выбранные фильтры | `AnalyticsService`, запросы SQL |
| A4 | ограничения карты и экспорта, требования к атрибуции | контроллеры, шаблоны Blade, Chart.js, Leaflet |
