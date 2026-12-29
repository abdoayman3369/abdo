<?php

namespace App\Policies;

use App\Policies\Concerns\ChecksStorePermission;
use App\Models\Customer;
use App\Models\User;

class CustomerPolicy
{
    use ChecksStorePermission;

    public function viewAny(User $user): bool { return $this->member(); }
    public function view(User $user, Customer $customer): bool { return $this->member(); }
    public function create(User $user): bool { return $this->allows('parties.manage'); }
    public function update(User $user, Customer $customer): bool { return $this->allows('parties.manage'); }
    public function delete(User $user, Customer $customer): bool { return $this->allows('parties.manage'); }
}
