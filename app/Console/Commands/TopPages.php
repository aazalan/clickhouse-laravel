<?php

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use ClickHouseDB\Client;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class TopPages extends Command
{
    protected $signature = 'analytics:top-pages
        {--from= : Первый день отчёта в формате YYYY-MM-DD}
        {--to= : Последний день отчёта в формате YYYY-MM-DD}
        {--limit=10 : Максимальное число страниц в отчёте}';

    protected $description = 'Показывает самые посещаемые страницы за период. 
        Если не передан диапазон дней, то по умолчанию покажет просмотры за последнюю неделю.';

    public function handle(Client $clickhouse): int
    {
        $today = CarbonImmutable::today('UTC');

        $options = [
            'from' => $this->option('from') ?? $today->subDays(6)->toDateString(),
            'to' => $this->option('to') ?? $today->toDateString(),
            'limit' => $this->option('limit'),
        ];

        $validator = Validator::make($options, [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'limit' => ['required', 'integer', 'min:1'],
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::INVALID;
        }

        $from = CarbonImmutable::parse($options['from'], 'UTC')->startOfDay();
        $until = CarbonImmutable::parse($options['to'], 'UTC')->startOfDay()->addDay();

        $rows = $clickhouse->selectWithParams(
            <<<'SQL'
                SELECT
                    path,
                    count() AS views,
                    uniqExact(visitor_id) AS unique_visitors
                FROM page_views
                WHERE occurred_at >= {from:DateTime('UTC')}
                  AND occurred_at < {until:DateTime('UTC')}
                GROUP BY path
                ORDER BY views DESC, path ASC
                LIMIT {limit:UInt64}
                SQL,
            [
                'from' => $from->toDateTimeString(),
                'until' => $until->toDateTimeString(),
                'limit' => (int) $options['limit'],
            ],
        )->rows();

        if ($rows === []) {
            $this->info('За выбранный период просмотров нет.');

            return self::SUCCESS;
        }

        $this->table(['Страница', 'Просмотры', 'Уникальные посетители'], $rows);

        return self::SUCCESS;
    }
}
