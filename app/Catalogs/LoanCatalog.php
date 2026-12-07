<?php

namespace App\Catalogs;

use App\Enums\LoanEventKind;
use App\Enums\PrepaymentStrategy;
use App\Models\Loan;
use App\Models\LoanEvent;
use App\Models\Workspace;
use App\Money\Decimal;
use App\Money\LoanProjection;
use App\Money\LoanSchedule;
use App\Money\MoneyConverter;
use App\Money\MoneyFormatter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The loan pages. What is owed today, the payoff date, interest paid and
 * still to pay, prepayments and statement balances, and the schedule by year.
 *
 * The plan the loan started with, without any events, is the comparison for
 * what the prepayments have saved. A preview adds one prepayment that is not
 * saved, to show its effect before it is recorded.
 */
class LoanCatalog
{
    public function __construct(
        private LoanSchedule $schedule,
        private MoneyConverter $converter,
        private MoneyFormatter $formatter,
    ) {}

    /**
     * @param  Collection<int, Loan>  $loans
     * @return array{loans: list<array<string, mixed>>, total: array{amount: string, currency: string, formatted: string, negative: bool}}
     */
    public function list(Collection $loans, string $display, Workspace $workspace): array
    {
        $today = $this->today();
        $total = Decimal::of('0');
        $rows = [];

        foreach ($loans->sortBy(fn (Loan $loan): string => mb_strtolower($loan->name)) as $loan) {
            $projection = $this->schedule->for($loan);
            $balance = $projection->balanceOn($today);
            $total = $total->add(Decimal::of($this->inBase($balance, $loan->currency, $workspace)));
            $payment = $projection->paymentAfter($today);

            $rows[] = [
                'id' => $loan->id,
                'name' => $loan->name,
                'icon' => $loan->icon,
                'currency' => $loan->currency,
                'balance' => $this->money($balance, $loan->currency),
                'display_balance' => $this->displayValue($balance, $loan->currency, $display, $workspace),
                'payment' => $payment === null ? null : $this->money($payment, $loan->currency),
                'payoff_label' => $this->dateLabel($projection->payoffDate()),
                'note' => $loan->note,
            ];
        }

        return [
            'loans' => $rows,
            'total' => $this->money(
                $this->converter->displayAmount($total->toString(MoneyConverter::SCALE), $display, $workspace),
                $display,
            ),
        ];
    }

    /**
     * @param  array{on: string, amount: string, strategy: PrepaymentStrategy, new_payment: string|null}|null  $preview
     * @return array<string, mixed>
     */
    public function detail(Loan $loan, string $display, Workspace $workspace, ?array $preview = null): array
    {
        $loan->loadMissing(['events', 'editor:id,name']);
        $today = $this->today();
        $projection = $this->schedule->for($loan);
        $original = $this->schedule->for($loan, []);
        $balance = $projection->balanceOn($today);
        $nextRow = $this->nextRow($projection, $today);
        $currency = $loan->currency;

        return [
            ...$this->form($loan),
            'balance' => $this->money($balance, $currency),
            'display_balance' => $this->displayValue($balance, $currency, $display, $workspace),
            'paid_percent' => $this->paidPercent($loan, $balance),
            'next_payment' => $nextRow === null ? null : [
                'date_label' => $this->dateLabel($nextRow['date']),
                'amount' => $this->money($nextRow['payment'], $currency),
                'interest' => $this->money($nextRow['interest'], $currency),
                'principal' => $this->money($nextRow['principal'], $currency),
            ],
            'payoff_label' => $this->dateLabel($projection->payoffDate()),
            'paid_off' => $projection->paidOff,
            'payments_left' => $projection->paymentsAfter($today),
            'time_left_label' => $this->duration($projection->paymentsAfter($today)),
            'interest_paid' => $this->money($projection->interestThrough($today), $currency),
            'interest_left' => $this->money($projection->interestAfter($today), $currency),
            'original' => [
                'payment' => $this->money($original->originalPayment, $currency),
                'payoff_label' => $this->dateLabel($original->payoffDate()),
                'interest_total' => $this->money($original->interestTotal(), $currency),
            ],
            'saved' => $this->comparison($original, $projection, $currency),
            'events' => array_reverse(array_map(
                fn (array $applied): array => $this->event($applied, $currency, $today),
                $projection->events,
            )),
            'years' => array_map(fn (array $year): array => [
                'year' => $year['year'],
                'payments' => $year['payments'],
                'paid' => $this->money($year['paid'], $currency),
                'interest' => $this->money($year['interest'], $currency),
                'principal' => $this->money($year['principal'], $currency),
                'balance' => $this->money($year['balance'], $currency),
            ], $projection->years()),
            'preview' => $preview === null ? null : $this->preview($loan, $projection, $preview),
            'updated_by' => $loan->editor?->name,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function form(Loan $loan): array
    {
        return [
            'id' => $loan->id,
            'name' => $loan->name,
            'icon' => $loan->icon,
            'currency' => $loan->currency,
            'principal' => Decimal::of((string) $loan->principal)->toString(2),
            'annual_rate' => rtrim(rtrim(Decimal::of((string) $loan->annual_rate)->toString(4), '0'), '.'),
            'term_months' => $loan->term_months,
            'started_on' => $loan->started_on->toDateString(),
            'started_on_label' => $loan->started_on->format('j M Y'),
            'payment' => $loan->payment === null ? null : Decimal::of((string) $loan->payment)->toString(2),
            'note' => $loan->note,
        ];
    }

    /**
     * @param  array{on: string, amount: string, strategy: PrepaymentStrategy, new_payment: string|null}  $preview
     * @return array<string, mixed>
     */
    private function preview(Loan $loan, LoanProjection $current, array $preview): array
    {
        $event = new LoanEvent([
            'kind' => LoanEventKind::Prepayment,
            'occurred_on' => $preview['on'],
            'amount' => $preview['amount'],
            'strategy' => $preview['strategy'],
            'new_payment' => $preview['new_payment'],
        ]);
        $withPreview = $this->schedule->for($loan, [...$loan->events, $event]);
        $after = CarbonImmutable::parse($preview['on'])->toDateString();
        $payment = $withPreview->paymentAfter($after);

        return [
            'payoff_label' => $this->dateLabel($withPreview->payoffDate()),
            'payment' => $payment === null ? null : $this->money($payment, $loan->currency),
            'payment_before' => ($before = $current->paymentAfter($after)) === null ? null : $this->money($before, $loan->currency),
            ...$this->comparison($current, $withPreview, $loan->currency),
        ];
    }

    /**
     * How much sooner, and how much less interest, the second plan is.
     *
     * @return array{months_sooner: int, time_sooner_label: string, interest_saved: array{amount: string, currency: string, formatted: string, negative: bool}}
     */
    private function comparison(LoanProjection $from, LoanProjection $to, string $currency): array
    {
        $months = count($from->rows) - count($to->rows);
        $saved = Decimal::of($from->interestTotal())->subtract(Decimal::of($to->interestTotal()));

        return [
            'months_sooner' => $months,
            'time_sooner_label' => $this->duration(abs($months)),
            'interest_saved' => $this->money($saved->toString(2), $currency),
        ];
    }

    /**
     * @param  array{event: LoanEvent, balance_before: string, balance_after: string, payment_after: string}  $applied
     * @return array<string, mixed>
     */
    private function event(array $applied, string $currency, string $today): array
    {
        $event = $applied['event'];

        return [
            'id' => $event->id,
            'kind' => $event->kind->value,
            'kind_label' => $event->kind->label(),
            'occurred_on_label' => $event->occurred_on->format('j M Y'),
            'planned' => $event->occurred_on->toDateString() > $today,
            'amount' => $this->money((string) $event->amount, $currency),
            'strategy_label' => $event->strategy?->label(),
            'balance_before' => $this->money($applied['balance_before'], $currency),
            'balance_after' => $this->money($applied['balance_after'], $currency),
            'payment_after' => $this->money($applied['payment_after'], $currency),
            'note' => $event->note,
        ];
    }

    /**
     * @return array{number: int, date: string, payment: string, interest: string, principal: string, balance: string}|null
     */
    private function nextRow(LoanProjection $projection, string $today): ?array
    {
        foreach ($projection->rows as $row) {
            if ($row['date'] > $today) {
                return $row;
            }
        }

        return null;
    }

    private function paidPercent(Loan $loan, string $balance): int
    {
        $principal = Decimal::of((string) $loan->principal);

        if ($principal->isZero()) {
            return 0;
        }

        $paid = $principal->subtract(Decimal::of($balance));

        if ($paid->isNegative()) {
            return 0;
        }

        return (int) $paid->multiply(Decimal::of('100'))->divide($principal, 0)->toString(0);
    }

    private function duration(int $months): string
    {
        $years = intdiv($months, 12);
        $rest = $months % 12;
        $parts = [];

        if ($years > 0) {
            $parts[] = $years === 1 ? '1 year' : "{$years} years";
        }

        if ($rest > 0 || $parts === []) {
            $parts[] = $rest === 1 ? '1 month' : "{$rest} months";
        }

        return implode(' ', $parts);
    }

    private function dateLabel(?string $date): ?string
    {
        return $date === null ? null : CarbonImmutable::parse($date)->format('j M Y');
    }

    private function today(): string
    {
        return CarbonImmutable::now()->toDateString();
    }

    private function inBase(string $amount, string $currency, Workspace $workspace): string
    {
        if ($currency === $workspace->base_currency) {
            return Decimal::of($amount)->toString(MoneyConverter::SCALE);
        }

        return $this->converter->baseAmount($amount, $currency, $workspace);
    }

    /**
     * @return array{amount: string, currency: string, formatted: string, negative: bool}|null
     */
    private function displayValue(string $amount, string $currency, string $display, Workspace $workspace): ?array
    {
        if ($currency === $display) {
            return null;
        }

        return $this->money(
            $this->converter->displayAmount($this->inBase($amount, $currency, $workspace), $display, $workspace),
            $display,
        );
    }

    /**
     * @return array{amount: string, currency: string, formatted: string, negative: bool}
     */
    private function money(string $amount, string $currency): array
    {
        $normalized = Decimal::of($amount)->toString(MoneyConverter::SCALE);

        return [
            'amount' => $normalized,
            'currency' => $currency,
            'formatted' => $this->formatter->format($normalized, $currency),
            'negative' => Decimal::of($normalized)->isNegative(),
        ];
    }
}
