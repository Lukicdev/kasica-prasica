<?php

namespace App\Actions\Loans;

use App\Models\Loan;
use App\Models\User;

class CreateLoan
{
    /**
     * @param  array{
     *     name: string,
     *     icon: string|null,
     *     currency: string,
     *     principal: string,
     *     annual_rate: string,
     *     term_months: int,
     *     started_on: string,
     *     payment: string|null,
     *     note: string|null
     * }  $attributes
     */
    public function handle(User $actor, array $attributes): Loan
    {
        return Loan::query()->create([
            ...$attributes,
            'workspace_id' => $actor->workspace_id,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);
    }
}
