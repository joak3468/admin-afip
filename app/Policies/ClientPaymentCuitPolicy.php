<?php

namespace App\Policies;

use App\Models\{ClientPaymentCuit, User};

class ClientPaymentCuitPolicy
{
    public function before(User $user, string $ability): bool|null
    {
        return $user->hasRole('Super Admin') ? true : null;
    }

    public function viewAny(User $user): bool { return $user->can('client_payment_cuits.viewAny'); }
    public function view(User $user, ClientPaymentCuit $m): bool { return $user->can('client_payment_cuits.view'); }
    public function create(User $user): bool { return $user->can('client_payment_cuits.create'); }
    public function update(User $user, ClientPaymentCuit $m): bool { return $user->can('client_payment_cuits.update'); }
    public function delete(User $user, ClientPaymentCuit $m): bool { return $user->can('client_payment_cuits.delete'); }
    public function deleteAny(User $user): bool { return $user->can('client_payment_cuits.deleteAny'); }
}
