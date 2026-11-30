<?php

/*
 * Slow pages (System Health → Slow pages): a web request that takes at
 * least this long, or runs more than this many database queries, is
 * recorded (route pattern only) so hot spots show up on their own.
 */
return [
    'record_slow_requests' => (bool) env('RECORD_SLOW_REQUESTS', true),

    'slow_request_ms' => (int) env('SLOW_REQUEST_MS', 1000),

    'slow_request_queries' => (int) env('SLOW_REQUEST_QUERIES', 100),

    // System Health flags a page that took at least this long in the last day.
    'very_slow_request_ms' => (int) env('VERY_SLOW_REQUEST_MS', 5000),

    // Slow queries (System Health → Slow queries): a database query that
    // takes at least this long is recorded, without its values, from pages,
    // queued jobs and scheduled commands alike.
    'record_slow_queries' => (bool) env('RECORD_SLOW_QUERIES', true),

    'slow_query_ms' => (int) env('SLOW_QUERY_MS', 500),

    // System Health flags a query that took at least this long in the last day.
    'very_slow_query_ms' => (int) env('VERY_SLOW_QUERY_MS', 2000),
];
