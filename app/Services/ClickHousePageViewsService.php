<?php

namespace App\Services;

use App\Models\AnalyticsOutboxEvent;
use App\Models\ClickHouse\PageView;
use Carbon\CarbonImmutable;
use ClickHouseDB\Client;
use Illuminate\Support\Collection;

class ClickHousePageViewsService
{
    public function __construct(private readonly Client $clickhouse) {}

    /** @param  Collection<int, AnalyticsOutboxEvent>  $events */
    public function insertBatch(Collection $events, string $batchId): void
    {
        $rows = $events->map(fn (AnalyticsOutboxEvent $event): string => json_encode([
            'event_id' => $event->event_id,
            'occurred_at' => $event->occurred_at,
            'path' => $event->path,
            'visitor_id' => $event->visitor_id,
        ], JSON_THROW_ON_ERROR));

        $this->clickhouse->write(
            "INSERT INTO page_views (event_id, occurred_at, path, visitor_id) FORMAT JSONEachRow\n".$rows->implode("\n")."\n",
            querySettings: [
                'async_insert' => 0,
                'insert_deduplicate' => 1,
                'insert_deduplication_token' => $batchId,
            ],
        );
    }

    /** @param  Collection<int, AnalyticsOutboxEvent>  $events */
    public function insertBatchV2(Collection $events, string $batchId): void
    {
        if ($events->isEmpty()) {
            return;
        }

        $rows = $events->map(fn (AnalyticsOutboxEvent $event): array => [
            'event_id' => $event->event_id,
            'occurred_at' => $event->occurred_at,
            'path' => $event->path,
            'visitor_id' => $event->visitor_id,
        ])->all();

        $settings = (new PageView)->getThisClient()->settings();
        $insertSettings = [
            'async_insert' => 0,
            'insert_deduplicate' => 1,
            'insert_deduplication_token' => $batchId,
        ];

        $previousSettings = [];

        foreach ($insertSettings as $name => $value) {
            $previousSettings[$name] = $settings->get($name);
        }

        try {
            $settings->apply($insertSettings);

            PageView::insertAssoc($rows);
        } finally {
            $settings->apply($previousSettings);
        }
    }

    public function rawRows(string $fromDate, string $toDate): array
    {
        $from = CarbonImmutable::parse($fromDate, 'UTC')->startOfDay();
        $until = CarbonImmutable::parse($toDate, 'UTC')->startOfDay()->addDay();

        return $this->clickhouse->selectWithParams(
            <<<'SQL'
                SELECT
                    toDate(occurred_at) AS day,
                    count() AS views,
                    uniqExact(visitor_id) AS unique_visitors
                FROM page_views
                WHERE occurred_at >= {from:DateTime('UTC')}
                  AND occurred_at < {until:DateTime('UTC')}
                GROUP BY day
                ORDER BY day
                SQL,
            [
                'from' => $from->toDateTimeString(),
                'until' => $until->toDateTimeString(),
            ],
        )->rows();
    }

    public function rollupRows(string $fromDate, string $toDate): array
    {
        return $this->clickhouse->selectWithParams(
            <<<'SQL'
                SELECT
                    day,
                    countMerge(views_state) AS views,
                    uniqExactMerge(visitors_state) AS unique_visitors
                FROM page_views_daily
                WHERE day >= {from:Date}
                  AND day <= {to:Date}
                GROUP BY day
                ORDER BY day
                SQL,
            ['from' => $fromDate, 'to' => $toDate],
        )->rows();
    }
}
