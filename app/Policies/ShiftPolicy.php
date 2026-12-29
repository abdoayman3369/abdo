<?php

namespace App\Policies;

use App\Policies\Concerns\ChecksStorePermission;
use App\Models\Shift;
use App\Models\User;

class ShiftPolicy
{
    use ChecksStorePermission;

    public function viewAny(User $user): bool { return $this->member(); }
    public function view(User $user, Shift $shift): bool { return $this->member(); }
    public function create(User $user): bool { return $this->allows('shifts.manage'); }
    public function update(User $user, Shift $shift): bool { return $this->allows('shifts.manage'); }
    public function delete(User $user, Shift $shift): bool { return $this->allows('shifts.manage'); }
}
