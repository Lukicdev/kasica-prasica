<?php

namespace App\Actions\Loans;

use App\Enums\LoanEventKind;
use App\Enums\PrepaymentStrategy;
use App\Models\Loan;
use App\Models\LoanEvent;
use App\Models\User;

class RecordLoanEvent
{
    /**
     * @param  array{
     *     kind: LoanEventKind,
     *     occurred_on: string,
     *     amount: string,
     *     strategy: PrepaymentStrategy|null,
     *     new_payment: string|null,
     *     note: string|null
     * }  $attributes
     */
    public function handle(Loan $loan, User $actor, array $attributes): LoanEvent
    {
        return $loan->events()->create([
            ...$attributes,
            'created_by' => $actor->id,
        ]);
    }
}
