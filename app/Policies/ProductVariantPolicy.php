<?php

namespace App\Policies;

use App\Policies\Concerns\ChecksStorePermission;
use App\Models\ProductVariant;
use App\Models\User;

class ProductVariantPolicy
{
    use ChecksStorePermission;

    public function viewAny(User $user): bool { return $this->member(); }
    public function view(User $user, ProductVariant $variant): bool { return $this->member(); }
    public function create(User $user): bool { return $this->allows('catalog.manage'); }
    public function update(User $user, ProductVariant $variant): bool { return $this->allows('catalog.manage'); }
    public function delete(User $user, ProductVariant $variant): bool { return $this->allows('catalog.manage'); }
}
