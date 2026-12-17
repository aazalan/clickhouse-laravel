<?php

namespace Database\Seeders;

use ClickHouseDB\Client;
use Illuminate\Database\Seeder;
use RuntimeException;

class ClickHousePageViewsDailySeeder extends Seeder
{
    /**
     * Pause inserts to page_views during the initial backfill.
     */
    public function run(Client $clickhouse): void
    {
        $objects = $clickhouse->select(<<<'SQL'
            SELECT name
            FROM system.tables
            WHERE database = currentDatabase()
              AND name IN ('page_views_daily', 'page_views_daily_mv')
            SQL)->rows();

        if (count($objects) === 2) {
            return;
        }

        if ($objects !== []) {
            throw new RuntimeException(
                'Установка дневной аналитики не завершена: найдена только таблица или только materialized view. Проверьте состояние объектов перед повторным запуском.',
            );
        }

        $aggregateViews = <<<'SQL'
            SELECT
                toDate(occurred_at) AS day,
                countState() AS views_state,
                uniqExactState(visitor_id) AS visitors_state
            FROM page_views
            GROUP BY day
            SQL;

        $clickhouse->write(<<<'SQL'
            CREATE TABLE page_views_daily
            (
                day Date,
                views_state AggregateFunction(count),
                visitors_state AggregateFunction(uniqExact, String)
            )
            ENGINE = AggregatingMergeTree
            ORDER BY day
            SETTINGS non_replicated_deduplication_window = 1000
            SQL);

        $clickhouse->write("INSERT INTO page_views_daily {$aggregateViews}");

        $clickhouse->write(<<<SQL
            CREATE MATERIALIZED VIEW page_views_daily_mv
            TO page_views_daily
            AS
            {$aggregateViews}
            SQL);
    }
}
