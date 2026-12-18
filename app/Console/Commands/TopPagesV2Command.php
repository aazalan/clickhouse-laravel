<?php

namespace App\Console\Commands;

use App\Models\ClickHouse\PageView;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use PhpClickHouseLaravel\RawColumn;

class TopPagesV2Command extends Command
{
    protected $signature = 'analytics:top-pages-v2
        {--from= : Первый день отчёта в формате YYYY-MM-DD}
        {--to= : Последний день отчёта в формате YYYY-MM-DD}
        {--limit=10 : Максимальное число страниц в отчёте}';

    protected $description = 'Показывает самые посещаемые страницы за период через модель PageView';

    public function handle(): int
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

        $rows = PageView::select([
            'path',
            new RawColumn('count()', 'views'),
            new RawColumn('uniqExact(visitor_id)', 'unique_visitors'),
        ])
            ->where('occurred_at', '>=', $from->toDateTimeString())
            ->where('occurred_at', '<', $until->toDateTimeString())
            ->groupBy('path')
            ->orderByDesc('views')
            ->orderByAsc('path')
            ->limit((int) $options['limit'])
            ->getRows();

        if ($rows === []) {
            $this->info('За выбранный период просмотров нет.');

            return self::SUCCESS;
        }

        $this->table(['Страница', 'Просмотры', 'Уникальные посетители'], $rows);

        return self::SUCCESS;
    }
}
