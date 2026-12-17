<?php

namespace App\Console\Commands;

use App\Services\ClickHousePageViewsService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class DailyPageViewsCommand extends Command
{
    protected $signature = 'analytics:daily
        {--from= : Первый день отчёта в формате YYYY-MM-DD}
        {--to= : Последний день отчёта в формате YYYY-MM-DD}
        {--source=raw : Источник данных (raw или rollup)}';

    protected $description = 'Показывает просмотры и уникальных посетителей по дням. 
        Если не передан диапазон дней, то по умолчанию покажет просмотры за последнюю неделю.';

    public function handle(ClickHousePageViewsService $pageViews): int
    {
        $today = CarbonImmutable::today('UTC');

        $dates = [
            'from' => $this->option('from') ?? $today->subDays(6)->toDateString(),
            'to' => $this->option('to') ?? $today->toDateString(),
            'source' => $this->option('source'),
        ];

        $validator = Validator::make($dates, [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'source' => ['required', 'in:raw,rollup'],
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::INVALID;
        }

        $rows = $dates['source'] === 'rollup'
            ? $pageViews->rollupRows($dates['from'], $dates['to'])
            : $pageViews->rawRows($dates['from'], $dates['to']);

        if ($rows === []) {
            $this->info('За выбранный период просмотров нет.');

            return self::SUCCESS;
        }

        $this->table(['Дата (UTC)', 'Просмотры', 'Уникальные посетители'], $rows);

        return self::SUCCESS;
    }
}
