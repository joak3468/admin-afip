<?php

namespace App\Policies;

use App\Models\{Invoice, User};

class InvoicePolicy
{
    public function before(User $user, string $ability): bool|null
    {
        return $user->hasRole('Super Admin') ? true : null;
    }

    public function viewAny(User $user): bool { return $user->can('invoices.viewAny'); }
    public function view(User $user, Invoice $i): bool { return $user->can('invoices.view'); }
    public function create(User $user): bool { return $user->can('invoices.create'); }
    public function update(User $user, Invoice $i): bool { return $user->can('invoices.update'); }
    public function delete(User $user, Invoice $i): bool { return $user->can('invoices.delete'); }
    public function deleteAny(User $user): bool { return $user->can('invoices.deleteAny'); }

    public function emit(User $user, Invoice $i): bool { return $user->can('invoices.emit'); }
    public function creditNote(User $user, Invoice $i): bool { return $user->can('invoices.credit_note'); }
    public function collect(User $user, Invoice $i): bool { return $user->can('invoices.collect'); }
    public function email(User $user, Invoice $i): bool { return $user->can('invoices.email'); }
    public function viewPdf(User $user, Invoice $i): bool { return $user->can('invoices.view_pdf'); }
    public function generatePdf(User $user, Invoice $i): bool { return $user->can('invoices.generate_pdf'); }
    public function markSent(User $user, Invoice $i): bool { return $user->can('invoices.mark_sent'); }
    public function cancel(User $user, Invoice $i): bool { return $user->can('invoices.cancel'); }
}
