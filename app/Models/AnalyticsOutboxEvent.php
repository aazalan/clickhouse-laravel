<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnalyticsOutboxEvent extends Model
{
    protected $table = 'analytics_outbox';

    protected $fillable = ['event_id', 'path', 'visitor_id', 'occurred_at'];
}
