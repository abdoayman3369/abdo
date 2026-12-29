<?php

namespace App\Policies;

use App\Policies\Concerns\ChecksStorePermission;
use App\Models\Manufacturer;
use App\Models\User;

class ManufacturerPolicy
{
    use ChecksStorePermission;

    public function viewAny(User $user): bool { return $this->member(); }
    public function view(User $user, Manufacturer $manufacturer): bool { return $this->member(); }
    public function create(User $user): bool { return $this->allows('parties.manage'); }
    public function update(User $user, Manufacturer $manufacturer): bool { return $this->allows('parties.manage'); }
    public function delete(User $user, Manufacturer $manufacturer): bool { return $this->allows('parties.manage'); }
}
