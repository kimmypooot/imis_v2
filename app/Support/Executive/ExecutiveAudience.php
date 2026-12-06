<?php

namespace App\Support\Executive;

use App\Enums\PermissionName;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Who receives the Executive Dashboard's alerts and weekly summary:
 * active accounts whose roles grant `executive.view`.
 */
final class ExecutiveAudience
{
    /**
     * @return Collection<int, User>
     */
    public static function members(): Collection
    {
        return User::query()->where('status', UserStatus::Active)
            ->whereHas('activeRoles.permissions', fn ($query) => $query->where('name', PermissionName::ExecutiveView->value))
            ->get();
    }

    /**
     * The part of the audience that also manages the dashboard: the only
     * people told about IMIS's own health, which top management doesn't see.
     *
     * @return Collection<int, User>
     */
    public static function managers(): Collection
    {
        return self::members()->filter(fn (User $user) => $user->hasPermission(PermissionName::ExecutiveManage->value))->values();
    }
}
