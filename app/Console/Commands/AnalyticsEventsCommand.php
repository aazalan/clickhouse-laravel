<?php

namespace App\Console\Commands;

use App\Models\ClickHouse\PageView;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class AnalyticsEventsCommand extends Command
{
    protected $signature = 'analytics:events
        {--from= : Первый день отчёта в формате YYYY-MM-DD}
        {--to= : Последний день отчёта в формате YYYY-MM-DD}
        {--path=* : Путь страницы (можно указать несколько раз)}
        {--visitor-id= : Идентификатор посетителя}
        {--page=1 : Номер страницы результатов}
        {--per-page=20 : Число событий на странице (до 100)}';

    protected $description = 'Показывает историю просмотров с фильтрацией и пагинацией';

    public function handle(): int
    {
        $today = CarbonImmutable::today('UTC');

        $options = [
            'from' => $this->option('from') ?? $today->subDays(6)->toDateString(),
            'to' => $this->option('to') ?? $today->toDateString(),
            'paths' => $this->option('path'),
            'visitor_id' => $this->option('visitor-id'),
            'page' => $this->option('page'),
            'per_page' => $this->option('per-page'),
        ];

        $validator = Validator::make($options, [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'paths' => ['array'],
            'paths.*' => ['required', 'string', 'starts_with:/', 'max:255'],
            'visitor_id' => ['nullable', 'string', 'max:100'],
            'page' => ['required', 'integer', 'min:1', 'max:'.intdiv(PHP_INT_MAX, 100)],
            'per_page' => ['required', 'integer', 'between:1,100'],
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::INVALID;
        }

        $from = CarbonImmutable::parse($options['from'], 'UTC')->startOfDay();
        $until = CarbonImmutable::parse($options['to'], 'UTC')->startOfDay()->addDay();

        $query = PageView::select(['occurred_at', 'path', 'visitor_id', 'event_id'])
            ->where('occurred_at', '>=', $from->toDateTimeString())
            ->where('occurred_at', '<', $until->toDateTimeString());

        if ($options['paths'] !== []) {
            $query->whereIn('path', $options['paths']);
        }

        if ($options['visitor_id'] !== null) {
            $query->where('visitor_id', '=', $options['visitor_id']);
        }

        $paginator = $query
            ->orderByDesc('occurred_at')
            ->orderByAsc('path')
            ->orderByAsc('visitor_id')
            ->orderByAsc('event_id')
            ->simplePaginate((int) $options['per_page'], page: (int) $options['page']);

        if ($paginator->isEmpty()) {
            $this->info('На выбранной странице просмотров нет.');

            return self::SUCCESS;
        }

        $this->table(['Дата и время (UTC)', 'Страница', 'Посетитель', 'ID события'], $paginator->items());

        $this->info('Страница '.$paginator->currentPage().' · Показано событий: '.$paginator->count());
        $this->line('Есть следующая страница: '.($paginator->hasMorePages() ? 'да' : 'нет'));

        return self::SUCCESS;
    }
}
