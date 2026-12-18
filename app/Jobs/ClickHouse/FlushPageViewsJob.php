<?php

namespace App\Jobs\ClickHouse;

use App\Models\AnalyticsOutboxEvent;
use App\Services\ClickHousePageViewsService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class FlushPageViewsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 30];

    public int $uniqueFor = 300;

    public function handle(ClickHousePageViewsService $pageViews): void
    {
        $batch = AnalyticsOutboxEvent::getBatch();

        if ($batch === null) {
            return;
        }

        ['batch_id' => $batchId, 'events' => $events] = $batch;
        $pageViews->insertBatchV2($events, $batchId);

        AnalyticsOutboxEvent::query()
            ->where('batch_id', $batchId)
            ->whereNull('delivered_at')
            ->update(['delivered_at' => now('UTC')]);
    }
}
