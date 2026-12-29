<?php

namespace App\Policies;

use App\Policies\Concerns\ChecksStorePermission;
use App\Models\User;

class PaymentPolicy
{
    use ChecksStorePermission;

    public function viewAny(User $user): bool { return $this->member(); }
    public function create(User $user): bool { return $this->allows('payments.create'); }
}
