<?php

namespace App\Policies;

use App\Models\ProvisionedServer;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class ProvisionedServerPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        // Users can view their own servers, admins can view all
        return $user->hasRole('admin') || true; // All authenticated users can view their own servers
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, ProvisionedServer $server): bool
    {
        // Users can only view their own servers, admins can view all
        return $user->hasRole('admin') || $server->user_id === $user->id;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        // Only users with appropriate permissions can create servers
        return $user->hasRole('admin') || $user->hasPermissionTo('create servers');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, ProvisionedServer $server): bool
    {
        // Users can only update their own servers, admins can update all
        return $user->hasRole('admin') || $server->user_id === $user->id;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, ProvisionedServer $server): bool
    {
        // Users can only delete their own servers, admins can delete all
        return $user->hasRole('admin') || $server->user_id === $user->id;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, ProvisionedServer $server): bool
    {
        return $user->hasRole('admin') || $server->user_id === $user->id;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, ProvisionedServer $server): bool
    {
        return $user->hasRole('admin') || $server->user_id === $user->id;
    }

    /**
     * Determine whether the user can run commands on the server.
     */
    public function runCommand(User $user, ProvisionedServer $server): bool
    {
        // Users can only run commands on their own servers, admins can run on all
        return $user->hasRole('admin') || $server->user_id === $user->id;
    }
}
