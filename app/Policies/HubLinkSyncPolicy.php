<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\HubLinkSyncRun;
use App\Models\User;

/**
 * Hub Links Sync reads and writes other systems' databases, so every part of
 * it needs `hub_links.sync` (Super Administrators pass via Gate::before).
 */
class HubLinkSyncPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::HubLinksSync->value);
    }

    public function view(User $user, HubLinkSyncRun $run): bool
    {
        return $this->viewAny($user);
    }

    public function sync(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function manageOverrides(User $user): bool
    {
        return $this->viewAny($user);
    }
}
