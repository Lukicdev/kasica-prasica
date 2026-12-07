<?php

namespace App\Money;

use App\Enums\LoanEventKind;
use App\Enums\PrepaymentStrategy;
use App\Models\Loan;
use App\Models\LoanEvent;
use Carbon\CarbonImmutable;

/**
 * Works out a loan month by month from its terms and events.
 *
 * Each payment pays the month's interest, balance × annual rate ÷ 12 rounded
 * to the cent, and the rest of the payment goes to principal. The last
 * payment is only what is left plus its interest.
 *
 * An event dated before a payment day counts before that payment. An event on
 * a payment day counts after it, so a statement balance for that day is the
 * balance after the payment, the way banks report it.
 *
 * A prepayment lowers the balance, then its strategy decides the payment:
 * shorten keeps it, lower spreads the balance over the payments still left,
 * and new payment uses the amount given. A statement balance replaces the
 * balance and keeps the payment.
 *
 * Only the annuity formula uses floating point, to find a payment or a number
 * of months. Balances, interest and principal stay exact decimals.
 */
class LoanSchedule
{
    /**
     * The longest schedule worked out. A payment that does not cover the
     * month's interest stops the schedule early, and the loan is not paid off.
     */
    public const int MAX_PAYMENTS = 1200;

    private const int RATE_SCALE = 10;

    /**
     * @param  iterable<LoanEvent>|null  $events  Defaults to the loan's saved events.
     */
    public function for(Loan $loan, ?iterable $events = null): LoanProjection
    {
        $events = $this->ordered($events ?? $loan->events);
        $rate = Decimal::of(
            Decimal::of((string) $loan->annual_rate)->divide(Decimal::of('1200'), self::RATE_SCALE)->toString(self::RATE_SCALE),
        );
        $started = CarbonImmutable::parse($loan->started_on->toDateString());
        $principal = Decimal::of((string) $loan->principal);
        $originalPayment = $loan->payment !== null
            ? Decimal::of((string) $loan->payment)
            : $this->annuity($principal, $rate, $loan->term_months);

        $balance = $principal;
        $payment = $originalPayment;
        $points = [['date' => $started->toDateString(), 'balance' => $balance->toString(2)]];
        $rows = [];
        $applied = [];
        $next = 0;
        $count = count($events);
        $number = 0;

        while ($number < self::MAX_PAYMENTS) {
            $due = $this->dueDate($started, $number + 1);
            $dueString = $due->toDateString();

            while ($next < $count && $events[$next]->occurred_on->toDateString() < $dueString) {
                [$balance, $payment, $applied[]] = $this->apply($events[$next], $balance, $payment, $rate);
                $points[] = ['date' => $events[$next]->occurred_on->toDateString(), 'balance' => $balance->toString(2)];
                $next++;
            }

            if (! $this->isPositive($balance)) {
                break;
            }

            $interest = $balance->multiply($rate)->round(2);

            if (! $this->isPositive($payment->subtract($interest))) {
                break;
            }

            $number++;
            $owed = $balance->add($interest);
            $amount = $this->isPositive($payment->subtract($owed)) || $payment->subtract($owed)->isZero() ? $owed : $payment;
            $toPrincipal = $amount->subtract($interest);
            $balance = $balance->subtract($toPrincipal)->round(2);

            $rows[] = [
                'number' => $number,
                'date' => $dueString,
                'payment' => $amount->toString(2),
                'interest' => $interest->toString(2),
                'principal' => $toPrincipal->toString(2),
                'balance' => $balance->toString(2),
            ];
            $points[] = ['date' => $dueString, 'balance' => $balance->toString(2)];

            while ($next < $count && $events[$next]->occurred_on->toDateString() === $dueString) {
                [$balance, $payment, $applied[]] = $this->apply($events[$next], $balance, $payment, $rate);
                $points[] = ['date' => $dueString, 'balance' => $balance->toString(2)];
                $next++;
            }
        }

        return new LoanProjection(
            startedOn: $started->toDateString(),
            originalPayment: $originalPayment->toString(2),
            rows: $rows,
            points: $points,
            events: $applied,
            paidOff: ! $this->isPositive($balance),
        );
    }

    /**
     * Equal monthly payment that repays the principal over the given months.
     */
    public function annuity(Decimal $principal, Decimal $monthlyRate, int $months): Decimal
    {
        if ($months <= 0) {
            return $principal;
        }

        $p = (float) $principal->toString(2);
        $r = (float) $monthlyRate->toString(self::RATE_SCALE);

        if ($r === 0.0) {
            return Decimal::of((string) round($p / $months, 2))->round(2);
        }

        $payment = $p * $r / (1 - (1 + $r) ** -$months);

        return Decimal::of(number_format($payment, 2, '.', ''));
    }

    /**
     * How many payments of this size it takes to repay the balance.
     */
    public function paymentsLeft(Decimal $balance, Decimal $monthlyRate, Decimal $payment): ?int
    {
        $b = (float) $balance->toString(2);
        $r = (float) $monthlyRate->toString(self::RATE_SCALE);
        $p = (float) $payment->toString(2);

        if ($b <= 0) {
            return 0;
        }

        if ($p <= 0) {
            return null;
        }

        if ($r === 0.0) {
            return (int) ceil($b / $p);
        }

        if ($p <= $b * $r) {
            return null;
        }

        $months = -log(1 - $r * $b / $p) / log(1 + $r);
        $nearest = round($months);

        return (int) (abs($months - $nearest) < 0.05 ? $nearest : ceil($months));
    }

    /**
     * @return array{0: Decimal, 1: Decimal, 2: array{event: LoanEvent, balance_before: string, balance_after: string, payment_after: string}}
     */
    private function apply(LoanEvent $event, Decimal $balance, Decimal $payment, Decimal $rate): array
    {
        $before = $balance;
        $amount = Decimal::of((string) $event->amount);

        if ($event->kind === LoanEventKind::Balance) {
            $balance = $amount;
        } else {
            $paid = $this->isPositive($amount->subtract($balance)) ? $balance : $amount;
            $balance = $balance->subtract($paid);

            $payment = match ($event->strategy ?? PrepaymentStrategy::Shorten) {
                PrepaymentStrategy::Shorten => $payment,
                PrepaymentStrategy::Lower => $this->lowered($before, $balance, $payment, $rate),
                PrepaymentStrategy::NewPayment => $event->new_payment !== null
                    ? Decimal::of((string) $event->new_payment)
                    : $payment,
            };
        }

        return [$balance, $payment, [
            'event' => $event,
            'balance_before' => $before->toString(2),
            'balance_after' => $balance->toString(2),
            'payment_after' => $payment->toString(2),
        ]];
    }

    /**
     * Spreads the new balance over the payments that were still left.
     */
    private function lowered(Decimal $before, Decimal $after, Decimal $payment, Decimal $rate): Decimal
    {
        if (! $this->isPositive($after)) {
            return $payment;
        }

        $left = $this->paymentsLeft($before, $rate, $payment);

        if ($left === null || $left === 0) {
            return $payment;
        }

        return $this->annuity($after, $rate, $left);
    }

    private function dueDate(CarbonImmutable $started, int $number): CarbonImmutable
    {
        $month = $started->startOfMonth()->addMonthsNoOverflow($number);

        return $month->setDay(min($started->day, $month->daysInMonth));
    }

    /**
     * @param  iterable<LoanEvent>  $events
     * @return list<LoanEvent>
     */
    private function ordered(iterable $events): array
    {
        $list = [];

        foreach ($events as $event) {
            $list[] = $event;
        }

        usort($list, fn (LoanEvent $left, LoanEvent $right): int => [
            $left->occurred_on->toDateString(),
            $left->id ?? PHP_INT_MAX,
        ] <=> [
            $right->occurred_on->toDateString(),
            $right->id ?? PHP_INT_MAX,
        ]);

        return $list;
    }

    private function isPositive(Decimal $value): bool
    {
        return ! $value->isZero() && ! $value->isNegative();
    }
}
