<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuditEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Application\ConnectHubRequest;
use App\Models\Application;
use App\Support\Hub\HubConnection;
use Illuminate\Http\RedirectResponse;

/**
 * Connect / Disconnect on a system's "Hub connection" tab in Manage Systems.
 * The work is in HubConnection; a new feed key goes back once, in the session.
 */
class HubConnectionController extends Controller
{
    public function __construct(private readonly HubConnection $hub) {}

    public function store(ConnectHubRequest $request, Application $application): RedirectResponse
    {
        $result = $this->hub->connect($application, $request->boolean('feed'));

        $this->audit()->record(AuditEvent::ApplicationHubConnected, "Connected system {$application->name} to the IMIS hub", $application, [
            'audience' => HubConnection::authority($application->url),
            'feed_key_generated' => $result['feed_key'] !== null,
            'cleared_launch_urls' => $result['cleared_launch_urls'],
        ]);

        $status = "**{$application->name}** is connected. Copy its settings into the system's .env.";

        if ($result['cleared_launch_urls'] > 0) {
            $status .= " **{$result['cleared_launch_urls']}** role launch URL(s) on other hosts were cleared.";
        }

        return back()
            ->with('hub_feed_key', $result['feed_key'] ? ['application_id' => $application->id, 'key' => $result['feed_key']] : null)
            ->with('status', $status);
    }

    public function destroy(Application $application): RedirectResponse
    {
        $this->authorize('update', $application);

        $this->hub->disconnect($application);
        $this->audit()->record(AuditEvent::ApplicationHubDisconnected, "Disconnected system {$application->name} from the IMIS hub", $application);

        $status = $this->hub->listedInConfig($application)
            ? "**{$application->name}** is disconnected here, but SSO_HUB_HOSTS still lists its host, so launches still sign people in."
            : "**{$application->name}** is disconnected. Launches no longer sign people in.";

        return back()->with('status', $status);
    }
}
