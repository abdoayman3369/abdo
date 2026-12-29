<?php

namespace App\Policies;

use App\Policies\Concerns\ChecksStorePermission;
use App\Models\Expense;
use App\Models\User;

class ExpensePolicy
{
    use ChecksStorePermission;

    public function viewAny(User $user): bool { return $this->member(); }
    public function view(User $user, Expense $expense): bool { return $this->member(); }
    public function create(User $user): bool { return $this->allows('expenses.manage'); }
    public function update(User $user, Expense $expense): bool { return $this->allows('expenses.manage'); }
    public function delete(User $user, Expense $expense): bool { return $this->allows('expenses.manage'); }
}
