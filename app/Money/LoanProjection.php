<?php

namespace App\Money;

use App\Models\LoanEvent;

/**
 * The result of LoanSchedule: every payment, and the balance after each
 * change, so the balance on any date can be looked up.
 */
final readonly class LoanProjection
{
    /**
     * @param  list<array{number: int, date: string, payment: string, interest: string, principal: string, balance: string}>  $rows
     * @param  list<array{date: string, balance: string}>  $points  In date order.
     * @param  list<array{event: LoanEvent, balance_before: string, balance_after: string, payment_after: string}>  $events
     */
    public function __construct(
        public string $startedOn,
        public string $originalPayment,
        public array $rows,
        public array $points,
        public array $events,
        public bool $paidOff,
    ) {}

    /**
     * What is owed at the end of the given day. Nothing is owed before the
     * loan starts.
     */
    public function balanceOn(string $date): string
    {
        $balance = '0.00';

        foreach ($this->points as $point) {
            if ($point['date'] > $date) {
                break;
            }

            $balance = $point['balance'];
        }

        return $balance;
    }

    /**
     * The payment due on the first payment day after the given date.
     */
    public function paymentAfter(string $date): ?string
    {
        foreach ($this->rows as $row) {
            if ($row['date'] > $date) {
                return $row['payment'];
            }
        }

        return null;
    }

    public function payoffDate(): ?string
    {
        if (! $this->paidOff || $this->rows === []) {
            return null;
        }

        return $this->rows[array_key_last($this->rows)]['date'];
    }

    public function paymentsAfter(string $date): int
    {
        return count(array_filter($this->rows, fn (array $row): bool => $row['date'] > $date));
    }

    public function interestTotal(): string
    {
        return $this->sum('interest', fn (array $row): bool => true);
    }

    public function interestAfter(string $date): string
    {
        return $this->sum('interest', fn (array $row): bool => $row['date'] > $date);
    }

    public function interestThrough(string $date): string
    {
        return $this->sum('interest', fn (array $row): bool => $row['date'] <= $date);
    }

    /**
     * Payments grouped by calendar year.
     *
     * @return list<array{year: int, payments: int, paid: string, interest: string, principal: string, balance: string}>
     */
    public function years(): array
    {
        /** @var array<int, array{year: int, payments: int, paid: Decimal, interest: Decimal, principal: Decimal, balance: string}> $years */
        $years = [];

        foreach ($this->rows as $row) {
            $year = (int) substr($row['date'], 0, 4);

            $years[$year] ??= [
                'year' => $year,
                'payments' => 0,
                'paid' => Decimal::of('0'),
                'interest' => Decimal::of('0'),
                'principal' => Decimal::of('0'),
                'balance' => $row['balance'],
            ];

            $years[$year]['payments']++;
            $years[$year]['paid'] = $years[$year]['paid']->add(Decimal::of($row['payment']));
            $years[$year]['interest'] = $years[$year]['interest']->add(Decimal::of($row['interest']));
            $years[$year]['principal'] = $years[$year]['principal']->add(Decimal::of($row['principal']));
        }

        $result = [];

        foreach ($years as $year) {
            $end = $year['year'].'-12-31';

            $result[] = [
                'year' => $year['year'],
                'payments' => $year['payments'],
                'paid' => $year['paid']->toString(2),
                'interest' => $year['interest']->toString(2),
                'principal' => $year['principal']->toString(2),
                'balance' => $this->balanceOn($end),
            ];
        }

        return $result;
    }

    /**
     * @param  'payment'|'interest'|'principal'  $field
     * @param  callable(array{number: int, date: string, payment: string, interest: string, principal: string, balance: string}): bool  $include
     */
    private function sum(string $field, callable $include): string
    {
        $total = Decimal::of('0');

        foreach ($this->rows as $row) {
            if ($include($row)) {
                $total = $total->add(Decimal::of($row[$field]));
            }
        }

        return $total->toString(2);
    }
}
