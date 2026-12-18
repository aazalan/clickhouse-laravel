<?php

namespace App\Console\Commands;

use App\Models\ClickHouse\PageView;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use PhpClickHouseLaravel\RawColumn;

class ActiveVisitorsCommand extends Command
{
    protected $signature = 'analytics:active-visitors
        {--from= : Первый день отчёта в формате YYYY-MM-DD}
        {--to= : Последний день отчёта в формате YYYY-MM-DD}
        {--min-views=5 : Минимальное число просмотров посетителя}
        {--limit=10 : Максимальное число посетителей в отчёте}';

    protected $description = 'Показывает посетителей с заданным минимальным числом просмотров за период';

    public function handle(): int
    {
        $today = CarbonImmutable::today('UTC');

        $options = [
            'from' => $this->option('from') ?? $today->subDays(6)->toDateString(),
            'to' => $this->option('to') ?? $today->toDateString(),
            'min_views' => $this->option('min-views'),
            'limit' => $this->option('limit'),
        ];

        $validator = Validator::make($options, [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'min_views' => ['required', 'integer', 'min:1'],
            'limit' => ['required', 'integer', 'min:1'],
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::INVALID;
        }

        $from = CarbonImmutable::parse($options['from'], 'UTC')->startOfDay();
        $until = CarbonImmutable::parse($options['to'], 'UTC')->startOfDay()->addDay();

        $rows = PageView::select([
            'visitor_id',
            new RawColumn('count()', 'views'),
            new RawColumn('uniqExact(path)', 'visited_pages'),
        ])
            ->where('occurred_at', '>=', $from->toDateTimeString())
            ->where('occurred_at', '<', $until->toDateTimeString())
            ->groupBy('visitor_id')
            ->having('views', '>=', (int) $options['min_views'])
            ->orderByDesc('views')
            ->orderByAsc('visitor_id')
            ->limit((int) $options['limit'])
            ->getRows();

        if ($rows === []) {
            $this->info('За выбранный период посетителей с такой активностью нет.');

            return self::SUCCESS;
        }

        $this->table(['Посетитель', 'Просмотры', 'Посещённые страницы'], $rows);

        return self::SUCCESS;
    }
}
