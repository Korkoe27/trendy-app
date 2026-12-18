<?php

namespace App\Traits;

use App\Models\Permission;

trait HasPermissions
{
    /**
     * Check if user can perform action on module
     */
    public function hasPermission($action, $module)
    {
        if (! $this->role) {
            return false;
        }

        $permission = Permission::where('role_id', $this->role_id)
            ->whereHas('module', function ($query) use ($module) {
                $query->where('name', $module);
            })
            ->first();

        if (! $permission) {
            return false;
        }

        $permissionField = 'can_'.$action;

        return $permission->$permissionField ?? false;
    }

    /**
     * May this user save the snooker coin count? The snooker counter (snooker_count) or whoever already
     * handles the coins at the bar (coin_requests modify).
     */
    public function canCountSnooker(): bool
    {
        return $this->hasPermission('modify', 'snooker_count') || $this->hasPermission('modify', 'coin_requests');
    }

    /**
     * True when the user can view this module and no other: a staff role built for one screen
     * (such as the snooker count) should land on that screen, not on pages showing sales.
     */
    public function onlyCanView(string $module): bool
    {
        if (! $this->role_id || ! $this->hasPermission('view', $module)) {
            return false;
        }

        return ! Permission::where('role_id', $this->role_id)
            ->where('can_view', true)
            ->whereHas('module', fn ($query) => $query->where('name', '!=', $module))
            ->exists();
    }

    /**
     * Check if user cannot perform action
     */
    public function lacksPermission($action, $module)
    {
        return ! $this->hasPermission($action, $module);
    }

    /**
     * Get all permissions for user's role
     */
    public function getPermissions()
    {
        if (! $this->role) {
            return collect();
        }

        return Permission::where('role_id', $this->role_id)
            ->with('module')
            ->get();
    }

    /**
     * Get modules user has access to
     */
    public function getAccessibleModules($action = 'view')
    {
        if (! $this->role) {
            return collect();
        }

        $permissionField = 'can_'.$action;

        return Permission::where('role_id', $this->role_id)
            ->where($permissionField, true)
            ->with('module')
            ->get()
            ->pluck('module');
    }
}
