<?php

namespace App\Support\Settings;

/**
 * The settings as read once during this request (or queue job): reading them
 * is otherwise a cache query on every Settings::get(), many times a page.
 * Registered as a scoped binding, so it starts empty for each request and each
 * queued job, and Settings::flush() empties it when a setting changes.
 */
class SettingsSnapshot
{
    /** @var array<string, string|int|bool|null>|null */
    public ?array $values = null;
}
