<?php

namespace Database\Factories;

use App\Enums\LoanEventKind;
use App\Enums\PrepaymentStrategy;
use App\Models\Loan;
use App\Models\LoanEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LoanEvent>
 */
class LoanEventFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'loan_id' => Loan::factory(),
            'kind' => LoanEventKind::Prepayment,
            'occurred_on' => '2026-06-15',
            'amount' => '10000.00',
            'strategy' => PrepaymentStrategy::Shorten,
            'new_payment' => null,
            'note' => null,
            'created_by' => null,
        ];
    }

    public function balance(string $amount): static
    {
        return $this->state(fn (array $attributes): array => [
            'kind' => LoanEventKind::Balance,
            'amount' => $amount,
            'strategy' => null,
        ]);
    }
}
