<?php

namespace App\Policies;

use App\Models\Service;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ServicePolicy {
    public function before(User $user, string $ability): bool|null
    {
        return $user->hasRole('Super Admin') ? true : null;
    }
    public function viewAny(User $user): bool { return $user->can('services.viewAny'); }
    public function view(User $user, Service $m): bool { return $user->can('services.view'); }
    public function create(User $user): bool { return $user->can('services.create'); }
    public function update(User $user, Service $m): bool { return $user->can('services.update'); }
    public function delete(User $user, Service $m): bool { return $user->can('services.delete'); }
    public function deleteAny(User $user): bool { return $user->can('services.deleteAny'); }
}
