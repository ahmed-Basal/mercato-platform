<?php

declare(strict_types=1);

namespace App\Shared\Platform\Observability;

use Illuminate\Support\Facades\Cache;

final class MetricsRegistry
{
    private const CACHE_KEY = 'mercato:metrics:http_requests';

    public function recordRequest(string $tenantSlug, string $method, int $statusCode, float $durationSeconds): void
    {
        /** @var array<string, array{count: int, duration_sum: float}> $counters */
        $counters = Cache::get(self::CACHE_KEY, []);
        $key = "{$tenantSlug}|{$method}|{$statusCode}";

        if (! isset($counters[$key])) {
            $counters[$key] = ['count' => 0, 'duration_sum' => 0.0];
        }

        $counters[$key]['count']++;
        $counters[$key]['duration_sum'] += $durationSeconds;

        Cache::put(self::CACHE_KEY, $counters, 3600);
    }

    public function exportPrometheus(): string
    {
        /** @var array<string, array{count: int, duration_sum: float}> $counters */
        $counters = Cache::get(self::CACHE_KEY, []);

        $lines = [
            '# HELP mercato_http_requests_total Total HTTP requests processed per tenant, method, and status code.',
            '# TYPE mercato_http_requests_total counter',
        ];

        foreach ($counters as $composite => $metrics) {
            [$tenant, $method, $status] = explode('|', $composite);
            $safeTenant = preg_replace('/[^a-zA-Z0-9_-]/', '_', $tenant) ?: 'unknown';
            $lines[] = sprintf(
                'mercato_http_requests_total{tenant="%s",method="%s",status="%s"} %d',
                $safeTenant,
                $method,
                $status,
                $metrics['count']
            );
        }

        $lines[] = '# HELP mercato_http_request_duration_seconds_sum Cumulative HTTP request duration in seconds.';
        $lines[] = '# TYPE mercato_http_request_duration_seconds_sum counter';

        foreach ($counters as $composite => $metrics) {
            [$tenant, $method, $status] = explode('|', $composite);
            $safeTenant = preg_replace('/[^a-zA-Z0-9_-]/', '_', $tenant) ?: 'unknown';
            $lines[] = sprintf(
                'mercato_http_request_duration_seconds_sum{tenant="%s",method="%s",status="%s"} %.6f',
                $safeTenant,
                $method,
                $status,
                $metrics['duration_sum']
            );
        }

        $lines[] = '# HELP mercato_process_memory_bytes Current PHP memory usage in bytes.';
        $lines[] = '# TYPE mercato_process_memory_bytes gauge';
        $lines[] = 'mercato_process_memory_bytes ' . memory_get_usage(true);

        return implode("\n", $lines) . "\n";
    }
}
