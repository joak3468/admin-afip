<?php

namespace App\Policies;

use App\Models\{Client, User};

class ClientPolicy
{
    public function before(User $user, string $ability): bool|null
    {
        return $user->hasRole('Super Admin') ? true : null;
    }

    public function viewAny(User $user): bool { return $user->can('clients.viewAny'); }
    public function view(User $user, Client $c): bool { return $user->can('clients.view'); }
    public function create(User $user): bool { return $user->can('clients.create'); }
    public function update(User $user, Client $c): bool { return $user->can('clients.update'); }
    public function delete(User $user, Client $c): bool { return $user->can('clients.delete'); }
    public function deleteAny(User $user): bool { return $user->can('clients.deleteAny'); }
}
