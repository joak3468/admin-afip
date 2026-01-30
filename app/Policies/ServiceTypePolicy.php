<?php

namespace App\Policies;

use App\Models\{ServiceType, User};

class ServiceTypePolicy
{
    public function before(User $user, string $ability): bool|null
    {
        return $user->hasRole('Super Admin') ? true : null;
    }

    public function viewAny(User $user): bool { return $user->can('service_types.viewAny'); }
    public function view(User $user, ServiceType $m): bool { return $user->can('service_types.view'); }
    public function create(User $user): bool { return $user->can('service_types.create'); }
    public function update(User $user, ServiceType $m): bool { return $user->can('service_types.update'); }
    public function delete(User $user, ServiceType $m): bool { return $user->can('service_types.delete'); }
    public function deleteAny(User $user): bool { return $user->can('service_types.deleteAny'); }
}
