<?php

namespace App\Console\Commands;

use ClickHouseDB\Client;
use Illuminate\Console\Command;

class PrepareClickHousePageViewsCommand extends Command
{
    protected $signature = 'analytics:prepare-clickhouse';

    protected $description = 'Подготавливает таблицу просмотров и включает дедупликацию пачек';

    public function handle(Client $clickhouse): int
    {
        $clickhouse->write(<<<'SQL'
            CREATE TABLE IF NOT EXISTS page_views
            (
                occurred_at DateTime('UTC'),
                path String,
                visitor_id String,
                event_id Nullable(UUID)
            )
            ENGINE = MergeTree
            ORDER BY (occurred_at, path)
            SQL);

        $clickhouse->write(
            'ALTER TABLE page_views ADD COLUMN IF NOT EXISTS event_id Nullable(UUID)',
        );

        $clickhouse->write(
            'ALTER TABLE page_views MODIFY SETTING non_replicated_deduplication_window = 1000',
        );

        $this->info('Таблица page_views готова к приёму просмотров.');

        return self::SUCCESS;
    }
}
