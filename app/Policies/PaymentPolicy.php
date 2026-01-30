<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class PaymentPolicy
{
    public function before(User $user, string $ability): bool|null
    {
        return $user->hasRole('Super Admin') ? true : null;
    }
    public function viewAny(User $user): bool { return $user->can('payments.viewAny'); }
    public function view(User $user, Payment $m): bool { return $user->can('payments.view'); }
    public function create(User $user): bool { return $user->can('payments.create'); }
    public function update(User $user, Payment $m): bool { return $user->can('payments.update'); }
    public function delete(User $user, Payment $m): bool { return $user->can('payments.delete'); }
    public function deleteAny(User $user): bool { return $user->can('payments.deleteAny'); }
}
