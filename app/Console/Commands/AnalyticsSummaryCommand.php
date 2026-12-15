<?php

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use ClickHouseDB\Client;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class AnalyticsSummaryCommand extends Command
{
    protected $signature = 'analytics:summary
        {--from= : Первый день отчёта в формате YYYY-MM-DD}
        {--to= : Последний день отчёта в формате YYYY-MM-DD}';

    protected $description = 'Показывает просмотры, уникальных посетителей и посещённые страницы за период. 
        Если не передан диапазон дней, то по умолчанию покажет за последнюю неделю.';

    public function handle(Client $clickhouse): int
    {
        $today = CarbonImmutable::today('UTC');

        $dates = [
            'from' => $this->option('from') ?? $today->subDays(6)->toDateString(),
            'to' => $this->option('to') ?? $today->toDateString(),
        ];

        $validator = Validator::make($dates, [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::INVALID;
        }

        $from = CarbonImmutable::parse($dates['from'], 'UTC')->startOfDay();
        $until = CarbonImmutable::parse($dates['to'], 'UTC')->startOfDay()->addDay();

        $rows = $clickhouse->selectWithParams(
            <<<'SQL'
                SELECT
                    count() AS views,
                    uniqExact(visitor_id) AS unique_visitors,
                    uniqExact(path) AS visited_pages
                FROM page_views
                WHERE occurred_at >= {from:DateTime('UTC')}
                  AND occurred_at < {until:DateTime('UTC')}
                SQL,
            [
                'from' => $from->toDateTimeString(),
                'until' => $until->toDateTimeString(),
            ],
        )->rows();

        $this->table(['Просмотры', 'Уникальные посетители', 'Посещённые страницы'], $rows);

        return self::SUCCESS;
    }
}
