<?php

namespace App\Support\System;

use App\Models\SlowQuery;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Throwable;

/**
 * Records database queries that take at least `performance.slow_query_ms`,
 * for System Health → Slow queries: from pages, queued jobs and scheduled
 * commands alike. Values are never kept: bindings aren't stored, and any
 * literal written into the SQL is replaced by `?`. Recording never gets in
 * the way: if it fails, the query's caller carries on as if nothing happened.
 */
class SlowQueryRecorder
{
    private const MAX_SQL_LENGTH = 4000;

    /** The queued job running now, if any (set by the queue's events). */
    private ?string $job = null;

    private bool $recording = false;

    public function register(): void
    {
        if (! config('performance.record_slow_queries')) {
            return;
        }

        DB::listen(function (QueryExecuted $query) {
            if ($query->time >= (int) config('performance.slow_query_ms')) {
                $this->record($query);
            }
        });

        Event::listen(JobProcessing::class, fn (JobProcessing $event) => $this->job = $event->job->resolveName());
        Event::listen(JobProcessed::class, fn () => $this->job = null);
    }

    public function record(QueryExecuted $query): void
    {
        // The insert below is a query too.
        if ($this->recording || str_contains($query->sql, 'slow_queries')) {
            return;
        }

        $this->recording = true;

        try {
            $sql = self::normalize($query->sql);

            SlowQuery::query()->create([
                'sql_hash' => sha1($sql),
                'sql' => mb_substr($sql, 0, self::MAX_SQL_LENGTH),
                'location' => self::location(),
                'source' => mb_substr($this->source(), 0, 255),
                'duration_ms' => (int) round($query->time),
            ]);
        } catch (Throwable) {
            // Recording is a nice-to-have: never fail the work over it.
        } finally {
            $this->recording = false;
        }
    }

    /**
     * The SQL with every literal value replaced by `?` and long `in (…)`
     * lists folded, so the same query groups together and no value (a name,
     * an ID number) is ever stored.
     */
    public static function normalize(string $sql): string
    {
        $sql = preg_replace("/'(?:[^'\\\\]|\\\\.|'')*'/s", '?', $sql);
        $sql = preg_replace('/(?<![\w.`"])-?\d+(?:\.\d+)?\b/', '?', $sql);
        $sql = preg_replace('/\(\s*\?(?:\s*,\s*\?)+\s*\)/', '(?, …)', $sql);

        return trim(preg_replace('/\s+/', ' ', $sql));
    }

    /**
     * The first file of IMIS's own code (not the framework's) that led to
     * the query, as "path:line".
     */
    private static function location(): ?string
    {
        $base = str_replace('\\', '/', base_path()).'/';

        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 60) as $frame) {
            $file = str_replace('\\', '/', $frame['file'] ?? '');

            if ($file === '' || ! str_starts_with($file, $base) || str_contains($file, '/vendor/') || $file === str_replace('\\', '/', __FILE__)) {
                continue;
            }

            $relative = substr($file, strlen($base));
            // The entry points say nothing about where the query came from.
            if (in_array($relative, ['artisan', 'public/index.php'], true)) {
                continue;
            }

            return mb_substr($relative.':'.($frame['line'] ?? 0), 0, 255);
        }

        return null;
    }

    /** The job, page (method and route pattern) or command that ran the query. */
    private function source(): string
    {
        if ($this->job !== null) {
            return 'Job '.$this->job;
        }

        $route = app()->bound('request') ? request()->route() : null;
        if ($route !== null) {
            return request()->method().' /'.ltrim($route->uri(), '/');
        }

        if (app()->runningInConsole()) {
            return trim('artisan '.($_SERVER['argv'][1] ?? ''));
        }

        return 'unknown';
    }
}
