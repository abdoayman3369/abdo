<?php

namespace App\Policies;

use App\Policies\Concerns\ChecksStorePermission;
use App\Models\Invoice;
use App\Models\User;

class InvoicePolicy
{
    use ChecksStorePermission;

    public function viewAny(User $user): bool { return $this->member(); }
    public function view(User $user, Invoice $invoice): bool { return $this->member(); }
    public function create(User $user): bool
    {
        return $this->allowsAny([
            'invoices.sales.create', 'invoices.purchase.create',
            'invoices.return_sales.create', 'invoices.return_purchase.create',
        ]);
    }
    public function update(User $user, Invoice $invoice): bool { return $this->create($user); }
    public function delete(User $user, Invoice $invoice): bool { return $this->create($user); }
    public function submit(User $user, Invoice $invoice): bool { return $this->create($user); }
    public function approve(User $user, Invoice $invoice): bool { return $this->allows('invoices.approve'); }
    public function void(User $user, Invoice $invoice): bool { return $this->allows('invoices.void'); }
    public function pay(User $user, Invoice $invoice): bool { return $this->allows('payments.create'); }
}
