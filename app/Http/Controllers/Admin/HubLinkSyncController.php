<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuditEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Application\UpdateHubDatabaseRequest;
use App\Models\Application;
use App\Models\HubLinkNameOverride;
use App\Models\HubLinkSyncRun;
use App\Support\Hub\HubDatabaseUnavailable;
use App\Support\Hub\HubLinkSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin → Hub Links Sync: checks each connected system's links to IMIS
 * people and fixes them (HubLinkSync). A check only reads, and its result is
 * kept for the person who ran it for half an hour; a sync runs a fresh check
 * and writes it, keeping every old value.
 */
class HubLinkSyncController extends Controller
{
    private const CHECK_MINUTES = 30;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', HubLinkSyncRun::class);

        $systems = Application::query()
            ->with(['hubLinkSyncRuns' => fn ($query) => $query->latest('id')->limit(1)->with('user:id,name')])
            ->orderByRaw('database_name is null')
            ->orderBy('name')
            ->get();

        return Inertia::render('Admin/HubLinks/Index', [
            'systems' => $systems->map(fn (Application $system) => $this->row($request, $system))->values(),
            'overrides' => HubLinkNameOverride::query()->orderBy('name')->get(['id', 'name', 'username']),
        ]);
    }

    public function check(Request $request, Application $application, HubLinkSync $sync): RedirectResponse
    {
        $this->authorize('sync', HubLinkSyncRun::class);

        $result = $this->runCheck($request, $application, $sync);

        return back()->with('status', match ($result['status']) {
            'unavailable' => "**{$application->name}**: **{$result['error']}**",
            'up_to_date' => "**{$application->name}** is up to date.",
            default => "**{$application->name}**: **{$result['to_change']}** to fix.",
        });
    }

    public function checkAll(Request $request, HubLinkSync $sync): RedirectResponse
    {
        $this->authorize('sync', HubLinkSyncRun::class);

        $results = Application::query()->whereNotNull('database_name')->orderBy('name')->get()
            ->map(fn (Application $application) => $this->runCheck($request, $application, $sync)['status']);

        $counts = $results->countBy();

        return back()->with('status', sprintf(
            'Checked **%d** %s: **%d** up to date, **%d** to fix, **%d** could not be opened.',
            $results->count(),
            str('system')->plural($results->count()),
            $counts['up_to_date'] ?? 0,
            $counts['to_change'] ?? 0,
            $counts['unavailable'] ?? 0,
        ));
    }

    public function sync(Request $request, Application $application, HubLinkSync $sync): RedirectResponse
    {
        $this->authorize('sync', HubLinkSyncRun::class);

        try {
            $run = $sync->apply($application, $request->user());
        } catch (HubDatabaseUnavailable $e) {
            return back()->with('error', "**{$application->name}**: {$e->getMessage()}");
        }

        // Show the state after the sync rather than the stale preview.
        $this->runCheck($request, $application, $sync);

        $message = "**{$application->name}**: **{$run->changed}** changed, **{$run->cleared}** cleared, **{$run->roles_changed}** ".str('role')->plural($run->roles_changed).' changed.';

        return $run->outcome === 'done'
            ? back()->with('status', $message)
            : back()->with('error', "{$message} Some columns were left as they were; check again for details.");
    }

    /** Sets where a system keeps its data (the same fields as Manage Systems → Database). */
    public function updateDatabase(UpdateHubDatabaseRequest $request, Application $application): RedirectResponse
    {
        $request->fillHubDatabase($application);
        $application->save();

        $this->audit()->recordChanges(AuditEvent::ApplicationUpdated, "Updated the database of system {$application->name}", $application);
        // The last check was for the old database.
        Cache::forget($this->cacheKey($request, $application));

        return back()->with('status', $application->database_name
            ? "**{$application->name}** now uses **{$application->database_name}**. Check it to see its links."
            : "**{$application->name}** no longer has a database set.");
    }

    /** The old and new values a sync wrote, to undo it by hand if needed. */
    public function run(HubLinkSyncRun $run): StreamedResponse
    {
        $this->authorize('view', $run);

        $name = str($run->application->short_name ?: $run->application->name)->slug().'-links-'.$run->created_at->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($run) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['table', 'column', 'row_id', 'old_value', 'new_value', 'label'], escape: '');
            foreach ($run->changes()->orderBy('id')->cursor() as $change) {
                fputcsv($handle, [$change->table_name, $change->column_name, $change->row_id, $change->old_value, $change->new_value, $change->label], escape: '');
            }
            fclose($handle);
        }, $name, ['Content-Type' => 'text/csv']);
    }

    public function storeOverride(Request $request): RedirectResponse
    {
        $this->authorize('manageOverrides', HubLinkSyncRun::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('hub_link_name_overrides', 'name')],
            'username' => ['required', 'string', 'max:255', Rule::exists('users', 'username')],
        ], ['username.exists' => 'No IMIS account has that username.']);

        $override = HubLinkNameOverride::create($data);
        $this->audit()->record(AuditEvent::HubLinkOverrideChanged, "Added hub link override {$override->name} → {$override->username}", $override);

        return back()->with('status', "**{$override->name}** now links to **{$override->username}**.");
    }

    public function destroyOverride(HubLinkNameOverride $override): RedirectResponse
    {
        $this->authorize('manageOverrides', HubLinkSyncRun::class);

        $override->delete();
        $this->audit()->record(AuditEvent::HubLinkOverrideChanged, "Removed hub link override {$override->name} → {$override->username}", $override);

        return back()->with('status', "Removed the override for **{$override->name}**.");
    }

    /**
     * @return array{status: string, to_change: int, error: ?string, report: ?array<string, mixed>}
     */
    private function runCheck(Request $request, Application $application, HubLinkSync $sync): array
    {
        try {
            $report = $sync->check($application);
            $result = ['status' => $report['to_change'] > 0 ? 'to_change' : 'up_to_date', 'to_change' => $report['to_change'], 'error' => null, 'report' => $report];
        } catch (HubDatabaseUnavailable $e) {
            $result = ['status' => 'unavailable', 'to_change' => 0, 'error' => $e->getMessage(), 'report' => null];
        }

        Cache::put($this->cacheKey($request, $application), $result, now()->addMinutes(self::CHECK_MINUTES));

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Request $request, Application $system): array
    {
        $last = $system->hubLinkSyncRuns->first();
        $check = $system->database_name
            ? Cache::get($this->cacheKey($request, $system), ['status' => 'unchecked', 'to_change' => 0, 'error' => null, 'report' => null])
            : ['status' => null, 'to_change' => 0, 'error' => null, 'report' => null];

        return [
            'id' => $system->id,
            'name' => $system->name,
            'short_name' => $system->short_name,
            'database_name' => $system->database_name,
            'database_username' => $system->database_username,
            'has_database_password' => filled($system->getRawOriginal('database_password')),
            ...$check,
            'last_run' => $last ? [
                'id' => $last->id,
                'at' => $last->created_at->toIso8601String(),
                'by' => $last->user?->name ?? 'Console',
                'changed' => $last->changed,
                'cleared' => $last->cleared,
                'roles_changed' => $last->roles_changed,
                'outcome' => $last->outcome,
            ] : null,
        ];
    }

    private function cacheKey(Request $request, Application $application): string
    {
        return "hub-links.check.{$application->id}.{$request->user()->id}";
    }
}
