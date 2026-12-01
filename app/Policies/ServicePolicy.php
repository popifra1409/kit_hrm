<?php

namespace App\Policies;

use App\Models\Service;
use App\Models\User;

class ServicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('manage_services') || $user->hasAnyRole(['super_admin', 'admin', 'drh']);
    }

    public function view(User $user, Service $service): bool
    {
        return $user->can('manage_services') || $user->hasAnyRole(['super_admin', 'admin', 'drh']);
    }

    public function create(User $user): bool
    {
        return $user->can('manage_services');
    }

    public function update(User $user, Service $service): bool
    {
        return $user->can('manage_services');
    }

    public function delete(User $user, Service $service): bool
    {
        return $user->can('manage_services');
    }

    public function restore(User $user, Service $service): bool
    {
        return $user->can('manage_services');
    }

    public function forceDelete(User $user, Service $service): bool
    {
        return $user->hasRole('super_admin') && $user->can('manage_services');
    }

    // Pas de « view_services » dans le catalogue : la corbeille suit le fallback de viewAny().
    public function viewTrashed(User $user): bool
    {
        return $user->can('manage_services') || $user->hasAnyRole(['super_admin', 'admin', 'drh']);
    }
}
