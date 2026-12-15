<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AnalyticsOutboxEvent extends Model
{
    protected $table = 'analytics_outbox';

    protected $fillable = ['event_id', 'path', 'visitor_id', 'occurred_at'];

    /** @return array{batch_id: string, events: Collection<int, AnalyticsOutboxEvent>}|null */
    public static function getBatch(): ?array
    {
        return DB::transaction(function (): ?array {
            $pending = self::query()->whereNull('delivered_at')->orderBy('id');
            $batchId = (clone $pending)->whereNotNull('batch_id')->value('batch_id');

            if ($batchId !== null) {
                return ['batch_id' => $batchId, 'events' => $pending->where('batch_id', $batchId)->get()];
            }

            $events = $pending->whereNull('batch_id')->limit(1000)->get();

            if ($events->isEmpty()) {
                return null;
            }

            $batchId = (string) Str::uuid();

            self::query()
                ->whereKey($events->modelKeys())
                ->update(['batch_id' => $batchId]);

            return ['batch_id' => $batchId, 'events' => $events];
        });
    }
}
