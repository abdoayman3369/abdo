<?php

namespace App\Policies;

use App\Policies\Concerns\ChecksStorePermission;
use App\Models\Cashbox;
use App\Models\User;

class CashboxPolicy
{
    use ChecksStorePermission;

    public function viewAny(User $user): bool { return $this->member(); }
    public function view(User $user, Cashbox $cashbox): bool { return $this->member(); }
    public function create(User $user): bool { return $this->allows('cashboxes.manage'); }
    public function update(User $user, Cashbox $cashbox): bool { return $this->allows('cashboxes.manage'); }
    public function delete(User $user, Cashbox $cashbox): bool { return $this->allows('cashboxes.manage'); }
}
