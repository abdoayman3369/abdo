<?php

namespace App\Policies;

use App\Policies\Concerns\ChecksStorePermission;
use App\Models\User;

class SettlementPolicy
{
    use ChecksStorePermission;

    public function create(User $user): bool { return $this->allows('payments.create'); }
}
