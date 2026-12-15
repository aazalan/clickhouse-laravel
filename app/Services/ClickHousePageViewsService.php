<?php

namespace App\Services;

use App\Models\AnalyticsOutboxEvent;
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
}
