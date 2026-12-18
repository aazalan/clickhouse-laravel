# ClickHouse Laravel

Учебный Laravel-проект по сбору и анализу просмотров страниц с помощью ClickHouse. Проект позволяет изучить пакетную загрузку событий, работу с колоночной базой данных, дедупликацию вставок, инкрементальные materialized views и Eloquent-подобные модели.

## Стек

- Laravel 13, PHP 8.5 и Laravel Sail.
- SQLite для сессий, очереди, кэша и хранения событий перед доставкой.
- ClickHouse 26.8 LTS для хранения и обработки аналитики.
- [smi2/phpclickhouse](https://github.com/smi2/phpClickHouse) для прямых SQL-запросов.
- [glushkovds/phpclickhouse-laravel](https://github.com/glushkovds/phpclickhouse-laravel) для работы с ClickHouse через модели и конструктор запросов.

## Как работает проект

`RecordPageViewMiddleware` сохраняет успешные GET-просмотры страниц `/`, `/docs`, `/docs/getting-started`, `/pricing` и `/blog` в таблицу `analytics_outbox` в SQLite. Для каждого просмотра создаётся UUID события, а идентификатор посетителя хранится в сессии браузера.

Планировщик каждые 10 секунд ставит `FlushPageViewsJob` в очередь `analytics`. Job закрепляет до 1 000 событий за пачкой, отправляет их в ClickHouse и заполняет `delivered_at` после подтверждения вставки. При повторной доставке используются тот же состав пачки и тот же токен дедупликации в пределах настроенного окна ClickHouse. В сервисе `ClickHousePageViewsService` есть две реализации вставки через прямой SQL и через модель `PageView`.

```mermaid
flowchart LR
    A[Посещение страницы] --> B[SQLite: analytics_outbox]
    S[Laravel Scheduler] --> J[FlushPageViewsJob]
    B --> J
    J --> C[ClickHouse: page_views]
    C --> V[page_views_daily_mv]
    V --> D[page_views_daily]
    C --> R[Artisan-отчёты]
    D --> R
```

- `page_views` хранит отдельные просмотры в таблице `MergeTree` с ключом сортировки по времени и пути.
- `page_views_daily` хранит дневные состояния счётчиков в `AggregatingMergeTree`.
- `page_views_daily_mv` обновляет дневные агрегаты при вставках в `page_views`. Для точного подсчёта уникальных посетителей используются `uniqExactState` и `uniqExactMerge`.

## Развёртывание локально

### 1. Подготовка

Потребуются работающий Docker Desktop (на macOS/Windows) или Docker Engine с Docker Compose (на Linux), PHP 8.5 и Composer 2. Приведённые команды рассчитаны на Bash/Zsh, на Windows их можно выполнить в WSL2.

Склонируйте репозиторий и перейдите в его корневую папку. На новой установке выполните:

```bash
cp .env.example .env
touch database/database.sqlite
composer install
```

Sail уже включён в зависимости проекта. `composer install` устанавливает версии библиотек из `composer.lock`.

### 2. Запуск ClickHouse

Один раз создайте контейнер с сервером ClickHouse и томом для его данных:

```bash
docker run -d \
  --name clickhouse-study \
  --ulimit nofile=262144:262144 \
  -p 127.0.0.1:8123:8123 \
  -v clickhouse-study-data:/var/lib/clickhouse \
  -e CLICKHOUSE_DB=analytics_study \
  -e CLICKHOUSE_USER=study \
  -e CLICKHOUSE_PASSWORD=study-local-password \
  clickhouse/clickhouse-server:26.8
```

Если контейнер уже создан, используйте `docker start clickhouse-study`. Указанный пароль предназначен для локального учебного окружения.

Проверить подключение можно с хост-машины. `curl` запросит пароль:

```bash
curl --fail-with-body --user study \
  --data-binary 'SELECT version(), currentDatabase()' \
  'http://127.0.0.1:8123/?database=analytics_study'
```

### 3. Настройка Laravel и запуск Sail

В файле `.env` установите следующие значения (добавьте отсутствующие ключи ClickHouse):

```dotenv
APP_URL=http://localhost:8080
APP_PORT=8080

DB_CONNECTION=sqlite
SESSION_DRIVER=database
QUEUE_CONNECTION=database
CACHE_STORE=database

CLICKHOUSE_HOST=host.docker.internal
CLICKHOUSE_PORT=8123
CLICKHOUSE_DATABASE=analytics_study
CLICKHOUSE_USERNAME=study
CLICKHOUSE_PASSWORD=study-local-password
CLICKHOUSE_SEED_ROWS=100000
```

Для SQLite оставьте `DB_DATABASE` закомментированным, чтобы Laravel использовал файл проекта внутри контейнера.

```bash
./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan config:clear
./vendor/bin/sail artisan migrate
```

Проверьте доступ к ClickHouse из контейнера Laravel:

```bash
./vendor/bin/sail exec laravel.test curl --fail-with-body http://host.docker.internal:8123/ping
```

Ожидаемый ответ — `Ok.`. Если сервер доступен с хост-машины, но недоступен из Sail (например, на Linux), подключите контейнер ClickHouse к сети Sail. Узнайте её имя командой `docker network ls` (обычно оно имеет суффикс `_sail`), затем выполните `docker network connect ИМЯ_СЕТИ clickhouse-study`. Укажите в `.env` `CLICKHOUSE_HOST=clickhouse-study`, выполните `./vendor/bin/sail artisan config:clear` и проверьте `/ping` по новому адресу внутри Sail.

### 4. Создание таблиц ClickHouse и заполнение данными

До запуска планировщика и воркера выполните сидеры последовательно:

```bash
./vendor/bin/sail artisan db:seed --class=ClickHousePageViewsSeeder
./vendor/bin/sail artisan db:seed --class=ClickHousePageViewsDailySeeder
```

Первый сидер создаёт `page_views`, добавляет колонку `event_id` при необходимости, включает окно дедупликации и генерирует тестовые просмотры за последние 30 дней. Количество строк регулируется через `CLICKHOUSE_SEED_ROWS` (100 000 по умолчанию). Каждый запуск добавляет новые тестовые данные.

Второй сидер создаёт `page_views_daily`, переносит в неё историю из `page_views` и создаёт `page_views_daily_mv`. Перенос выполняется один раз. Если таблица и представление уже существуют, сидер пропускает запись. Если найдена только таблица или только представление, сидер сообщает о незавершённой установке.

Во время первого переноса истории остановите любые вставки в `page_views`, чтобы новые события не попали между переносом и созданием представления. После установки очередные вставки автоматически обновляют дневные агрегаты.

### 5. Запуск фоновой доставки

Откройте два отдельных терминала в корне проекта.

Запустите планировщик в первом терминале:

```bash
./vendor/bin/sail artisan schedule:work
```

Запустите воркер во втором терминале:

```bash
./vendor/bin/sail artisan queue:work database --queue=analytics --timeout=30
```

Откройте [http://localhost:8080/docs](http://localhost:8080/docs) и перейдите по ссылкам на другие страницы. Новые просмотры сохраняются в SQLite, после очередного прохода планировщика отправляются в ClickHouse и становятся доступными в отчётах.

## Команды аналитики

Все команды принимают `--from` и `--to` в формате `YYYY-MM-DD`. Обе даты включены. По умолчанию используется период из последних семи календарных дней по UTC, включая сегодня. Результаты выводятся в терминал.

| Команда | Отчёт |
|---|---|
| `analytics:daily` | Просмотры и уникальные посетители по дням. Источник `--source=raw\|rollup`. |
| `analytics:summary` | Общее число просмотров, уникальных посетителей и посещённых страниц. |
| `analytics:top-pages` | Популярные страницы через прямой SQL. |
| `analytics:top-pages-v2` | Тот же отчёт через модель `PageView`. |
| `analytics:events` | История просмотров с фильтрами по пути, посетителю и пагинацией. |
| `analytics:active-visitors` | Посетители с заданным минимальным числом просмотров. |

Примеры:

```bash
./vendor/bin/sail artisan analytics:daily --source=raw
./vendor/bin/sail artisan analytics:daily --source=rollup
./vendor/bin/sail artisan analytics:summary
./vendor/bin/sail artisan analytics:top-pages --limit=5
./vendor/bin/sail artisan analytics:top-pages-v2 --limit=5
./vendor/bin/sail artisan analytics:events --path=/docs --path=/blog --page=1 --per-page=10
./vendor/bin/sail artisan analytics:active-visitors --min-views=5 --limit=10
```

Например, для отчёта с начала текущего месяца по сегодня в UTC:

```bash
./vendor/bin/sail artisan analytics:daily --from="$(date -u +%Y-%m-01)" --to="$(date -u +%F)" --source=rollup
```

Для просмотра всех параметров конкретной команды используйте `--help`.

## Проверка доставки событий

Откройте Tinker и посмотрите последнее сохранённое событие:

```bash
./vendor/bin/sail artisan tinker
```

```php
App\Models\AnalyticsOutboxEvent::query()
    ->latest('id')
    ->first(['event_id', 'path', 'batch_id', 'delivered_at']);
```

После доставки события `batch_id` и `delivered_at` будут заполнены. Отчёты `analytics:daily --source=raw` и `analytics:daily --source=rollup` должны совпадать за один и тот же период после завершения вставок.

Для ручного запуска доставки при остановленных планировщике и воркере:

```bash
./vendor/bin/sail artisan tinker --execute='\App\Jobs\ClickHouse\FlushPageViewsJob::dispatch()->onConnection("database")->onQueue("analytics");'
./vendor/bin/sail artisan queue:work database --queue=analytics --stop-when-empty --timeout=30
```

## Остановка и повторный запуск

Остановите планировщик и воркер через Ctrl+C. Затем:

```bash
./vendor/bin/sail down
docker stop clickhouse-study
```

При следующем запуске используйте `docker start clickhouse-study` и `./vendor/bin/sail up -d`. Данные SQLite и ClickHouse сохраняются. Запустите планировщик и воркер заново.

## Документация

- [ClickHouse SQL Reference](https://clickhouse.com/docs/reference/syntax)
- [Инкрементальные materialized views](https://clickhouse.com/docs/concepts/features/materialized-views/incremental-materialized-view)
- [Дедупликация повторных вставок в ClickHouse](https://clickhouse.com/docs/concepts/features/operations/insert/deduplicating-inserts-on-retries)
- [Laravel Sail](https://laravel.com/docs/13.x/sail)
