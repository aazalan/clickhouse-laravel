<?php

namespace App\Http\Middleware;

use App\Models\AnalyticsOutboxEvent;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class RecordPageViewMiddleware
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethod('GET') || $response->getStatusCode() !== Response::HTTP_OK) {
            return $response;
        }

        $session = $request->session();
        $visitorId = $session->get('analytics.visitor_id');

        if ($visitorId === null) {
            $visitorId = (string) Str::uuid();
            $session->put('analytics.visitor_id', $visitorId);
        }

        AnalyticsOutboxEvent::query()->create([
            'event_id' => (string) Str::uuid(),
            'path' => $request->getPathInfo(),
            'visitor_id' => $visitorId,
            'occurred_at' => now('UTC'),
        ]);

        return $response;
    }
}
