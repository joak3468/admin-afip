<?php

namespace App\Policies;

use App\Models\Location;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class LocationPolicy
{
    public function before(User $user, string $ability): bool|null
    {
        return $user->hasRole('Super Admin') ? true : null;
    }
    public function viewAny(User $user): bool { return $user->can('locations.viewAny'); }
    public function view(User $user, Location $m): bool { return $user->can('locations.view'); }
    public function create(User $user): bool { return $user->can('locations.create'); }
    public function update(User $user, Location $m): bool { return $user->can('locations.update'); }
    public function delete(User $user, Location $m): bool { return $user->can('locations.delete'); }
    public function deleteAny(User $user): bool { return $user->can('locations.deleteAny'); }
}
