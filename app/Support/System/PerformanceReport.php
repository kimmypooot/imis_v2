<?php

namespace App\Support\System;

use App\Models\SlowQuery;
use App\Models\SlowRequest;
use Illuminate\Foundation\Application;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PDO;
use Throwable;

/**
 * What System Health shows beyond its checks: slow pages and slow queries
 * over a period, the latest failed background jobs, and the server's
 * software. Nothing personal: pages are route patterns, queries carry no
 * values, and a failed job shows only its class and the error's first line.
 */
class PerformanceReport
{
    /** The periods System Health offers, in days. */
    public const PERIODS = [1, 7, 30];

    public const DEFAULT_PERIOD = 7;

    private const LIST_LIMIT = 15;

    private const FAILED_JOBS_LIMIT = 10;

    public static function period(mixed $days): int
    {
        return in_array((int) $days, self::PERIODS, true) ? (int) $days : self::DEFAULT_PERIOD;
    }

    /**
     * The pages that were slow in the period, slowest first: how often, the
     * average and worst time, and the most queries one request ran.
     *
     * @return array<int, array{method: string, route: string, count: int, avg_ms: int, max_ms: int, max_queries: int, last_at: ?string}>
     */
    public function slowPages(int $days): array
    {
        if (! Schema::hasTable('slow_requests')) {
            return [];
        }

        return SlowRequest::query()
            ->where('created_at', '>=', now()->subDays($days))
            ->selectRaw('method, route, count(*) as hits, avg(duration_ms) as avg_ms, max(duration_ms) as max_ms, max(queries) as max_queries, max(created_at) as last_at')
            ->groupBy('method', 'route')
            ->orderByDesc('max_ms')
            ->limit(self::LIST_LIMIT)
            ->toBase()
            ->get()
            ->map(fn (object $row) => [
                'method' => $row->method,
                'route' => '/'.ltrim($row->route, '/'),
                'count' => (int) $row->hits,
                'avg_ms' => (int) round((float) $row->avg_ms),
                'max_ms' => (int) $row->max_ms,
                'max_queries' => (int) $row->max_queries,
                'last_at' => self::iso($row->last_at),
            ])
            ->all();
    }

    /**
     * The queries that were slow in the period, one row per query and the
     * place in the code that ran it, slowest first.
     *
     * @return array<int, array{sql: string, location: ?string, source: string, count: int, avg_ms: int, max_ms: int, last_at: ?string}>
     */
    public function slowQueries(int $days): array
    {
        if (! Schema::hasTable('slow_queries')) {
            return [];
        }

        return SlowQuery::query()
            ->where('created_at', '>=', now()->subDays($days))
            ->selectRaw('sql_hash, location, max(`sql`) as query_sql, max(source) as source, count(*) as hits, avg(duration_ms) as avg_ms, max(duration_ms) as max_ms, max(created_at) as last_at')
            ->groupBy('sql_hash', 'location')
            ->orderByDesc('max_ms')
            ->limit(self::LIST_LIMIT)
            ->toBase()
            ->get()
            ->map(fn (object $row) => [
                'sql' => (string) $row->query_sql,
                'location' => $row->location,
                'source' => (string) $row->source,
                'count' => (int) $row->hits,
                'avg_ms' => (int) round((float) $row->avg_ms),
                'max_ms' => (int) $row->max_ms,
                'last_at' => self::iso($row->last_at),
            ])
            ->all();
    }

    /**
     * How many slow pages and slow queries were recorded in the period.
     *
     * @return array{pages: int, queries: int}
     */
    public function counts(int $days): array
    {
        $since = now()->subDays($days);

        return [
            'pages' => Schema::hasTable('slow_requests') ? SlowRequest::query()->where('created_at', '>=', $since)->count() : 0,
            'queries' => Schema::hasTable('slow_queries') ? SlowQuery::query()->where('created_at', '>=', $since)->count() : 0,
        ];
    }

    /**
     * The latest failed background jobs: which job, on which queue, when,
     * and the first line of the error.
     *
     * @return array{total: int, latest: array<int, array{id: int, job: string, queue: string, failed_at: ?string, error: string}>}
     */
    public function failedJobs(): array
    {
        if (! Schema::hasTable('failed_jobs')) {
            return ['total' => 0, 'latest' => []];
        }

        $latest = DB::table('failed_jobs')
            ->orderByDesc('failed_at')
            ->orderByDesc('id')
            ->limit(self::FAILED_JOBS_LIMIT)
            ->get(['id', 'queue', 'payload', 'exception', 'failed_at'])
            ->map(fn (object $row) => [
                'id' => (int) $row->id,
                'job' => class_basename((string) (json_decode((string) $row->payload, true)['displayName'] ?? 'Unknown job')),
                'queue' => (string) $row->queue,
                'failed_at' => self::iso($row->failed_at),
                'error' => Str::limit(trim(strtok((string) $row->exception, "\n") ?: ''), 200),
            ])
            ->all();

        return ['total' => DB::table('failed_jobs')->count(), 'latest' => $latest];
    }

    /**
     * The software the IMIS runs on, for whoever looks into a problem.
     *
     * @return array<int, array{label: string, value: string}>
     */
    public function environment(): array
    {
        $database = DB::connection()->getDriverName();
        try {
            $database .= ' '.DB::connection()->getPdo()->getAttribute(PDO::ATTR_SERVER_VERSION);
        } catch (Throwable) {
            // The driver name alone will do.
        }

        return [
            ['label' => 'Environment', 'value' => (string) app()->environment()],
            ['label' => 'PHP', 'value' => PHP_VERSION],
            ['label' => 'Laravel', 'value' => Application::VERSION],
            ['label' => 'Database', 'value' => $database],
            ['label' => 'Server', 'value' => PHP_OS_FAMILY.' '.php_uname('r')],
            ['label' => 'Time zone', 'value' => (string) config('app.timezone')],
            ['label' => 'Cache, queue, sessions', 'value' => implode(', ', [config('cache.default'), config('queue.default'), config('session.driver')])],
            ['label' => 'PHP memory limit', 'value' => (string) ini_get('memory_limit')],
            ['label' => 'Largest upload', 'value' => (string) ini_get('upload_max_filesize')],
        ];
    }

    private static function iso(mixed $value): ?string
    {
        return $value ? Carbon::parse($value)->toIso8601String() : null;
    }
}
