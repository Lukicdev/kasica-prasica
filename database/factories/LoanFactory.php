<?php

namespace Database\Factories;

use App\Models\Loan;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Loan>
 */
class LoanFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => fn (): int => Workspace::shared()->id,
            'name' => 'Mortgage',
            'icon' => null,
            'currency' => 'RSD',
            'principal' => '120000.00',
            'annual_rate' => '6.0000',
            'term_months' => 12,
            'started_on' => '2026-01-15',
            'payment' => null,
            'note' => null,
            'created_by' => null,
            'updated_by' => null,
        ];
    }

    public function inCurrency(string $currency): static
    {
        return $this->state(fn (array $attributes): array => [
            'currency' => $currency,
        ]);
    }
}
