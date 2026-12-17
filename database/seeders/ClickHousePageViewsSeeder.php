<?php

namespace Database\Seeders;

use ClickHouseDB\Client;
use Illuminate\Database\Seeder;
use InvalidArgumentException;

class ClickHousePageViewsSeeder extends Seeder
{
    public function run(Client $client): void
    {
        $total = filter_var(config('clickhouse.seed_rows'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        if ($total === false) {
            throw new InvalidArgumentException('CLICKHOUSE_SEED_ROWS must be a positive integer.');
        }

        $client->write(<<<'SQL'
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

        $client->write(
            'ALTER TABLE page_views ADD COLUMN IF NOT EXISTS event_id Nullable(UUID)',
        );

        $client->write(
            'ALTER TABLE page_views MODIFY SETTING non_replicated_deduplication_window = 1000',
        );

        $batchSize = 10_000;
        $paths = ['/', '/docs', '/docs/getting-started', '/pricing', '/blog'];
        $columns = ['occurred_at', 'path', 'visitor_id'];
        $end = now()->timestamp;
        $start = $end - 30 * 86_400;

        for ($inserted = 0; $inserted < $total; $inserted += $batchSize) {
            $batch = [];
            $size = min($batchSize, $total - $inserted);

            for ($row = 0; $row < $size; $row++) {
                $batch[] = [
                    gmdate('Y-m-d H:i:s', mt_rand($start, $end)),
                    $paths[array_rand($paths)],
                    'mock-visitor-'.mt_rand(1, 10_000),
                ];
            }

            $client->insert('page_views', $batch, $columns);
        }
    }
}
