<?php

namespace App\Actions\Loans;

use App\Models\Loan;
use App\Models\User;

class UpdateLoan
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
    public function handle(Loan $loan, User $actor, array $attributes): Loan
    {
        $loan->update([
            ...$attributes,
            'updated_by' => $actor->id,
        ]);

        return $loan;
    }
}
