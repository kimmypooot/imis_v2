<?php

namespace App\Support\Hub;

use App\Models\Application;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Opens a connected system's database on IMIS's own MySQL server, with
 * IMIS's login unless the system has its own (Admin → Systems → Database).
 * Each system gets its own named connection, `hub_<id>`.
 */
class HubDatabase
{
    public function connection(Application $application): Connection
    {
        if (blank($application->database_name)) {
            throw new HubDatabaseUnavailable("{$application->name} has no database set.");
        }

        $name = $this->connectionName($application);
        $config = config('database.connections.'.config('database.default'));
        $config['database'] = $application->database_name;
        $config['prefix'] = '';

        if (filled($application->database_username)) {
            $config['username'] = $application->database_username;
            $config['password'] = (string) $application->database_password;
        }

        config(["database.connections.{$name}" => $config]);
        DB::purge($name);

        try {
            $connection = DB::connection($name);
            $connection->select('select 1');
        } catch (Throwable $e) {
            $this->forget($application);

            throw new HubDatabaseUnavailable("Can't open {$application->database_name}: ".$this->reason($e));
        }

        return $connection;
    }

    public function forget(Application $application): void
    {
        DB::purge($this->connectionName($application));
    }

    private function connectionName(Application $application): string
    {
        return "hub_{$application->id}";
    }

    /** The driver's message without the DSN or SQL that follows it. */
    private function reason(Throwable $e): string
    {
        $message = $e->getPrevious()?->getMessage() ?? $e->getMessage();

        return trim(preg_replace('/\s*\(Connection: .*$/s', '', $message));
    }
}
