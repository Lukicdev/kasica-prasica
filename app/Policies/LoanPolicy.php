<?php

namespace App\Policies;

use App\Models\Loan;
use App\Models\User;

class LoanPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Loan $loan): bool
    {
        return $this->sharesWorkspace($user, $loan);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Loan $loan): bool
    {
        return $this->sharesWorkspace($user, $loan);
    }

    public function delete(User $user, Loan $loan): bool
    {
        return $this->sharesWorkspace($user, $loan);
    }

    private function sharesWorkspace(User $user, Loan $loan): bool
    {
        return $user->workspace_id === $loan->workspace_id;
    }
}
