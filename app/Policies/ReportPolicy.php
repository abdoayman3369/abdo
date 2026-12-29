<?php

namespace App\Policies;

use App\Models\User;
use App\Policies\Concerns\ChecksStorePermission;

class ReportPolicy
{
    use ChecksStorePermission;

    public function view(User $user): bool
    {
        return $this->allows('reports.view');
    }
}
