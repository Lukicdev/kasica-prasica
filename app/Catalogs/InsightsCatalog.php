<?php

namespace App\Catalogs;

use App\Enums\CategoryKind;
use App\Enums\TransactionType;
use App\Models\Account;
use App\Models\Asset;
use App\Models\BudgetMonth;
use App\Models\Category;
use App\Models\CategoryBudget;
use App\Models\Loan;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Workspace;
use App\Money\AccountBalance;
use App\Money\Decimal;
use App\Money\LoanProjection;
use App\Money\LoanSchedule;
use App\Money\MoneyConverter;
use App\Support\CalendarMonth;
use App\Support\InsightsPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Income against spending, and net worth, over the chosen period.
 *
 * Income and spending are the sums of those transactions in the base currency.
 * Net worth is account balances plus asset values, minus what is still owed
 * on loans, on each date. Loan balances come from each loan's schedule.
 *
 * Averages cover the months of the same period, leaving out the current
 * month while it is still running, so a half-finished month does not pull
 * them down.
 */
class InsightsCatalog
{
    public function __construct(
        private MoneyConverter $converter,
        private AccountBalance $balances,
        private LoanSchedule $schedule,
    ) {}

    /**
     * @return array{
     *     period: array<string, mixed>,
     *     trends: array<string, mixed>,
     *     averages: array<string, mixed>,
     *     net_worth: array<string, mixed>
     * }
     */
    public function page(User $user, InsightsPeriod $period): array
    {
        $workspace = $user->workspace;
        $display = $user->display_currency;

        return [
            'period' => $period->toArray(),
            'trends' => $this->trends($workspace, $display, $period),
            'averages' => $this->averages($workspace, $display, $period),
            'net_worth' => $this->netWorth($workspace, $display, $period),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function trends(Workspace $workspace, string $display, InsightsPeriod $period): array
    {
        $points = $period->buckets();
        $transactions = Transaction::query()
            ->whereBelongsTo($workspace)
            ->whereIn('type', [TransactionType::Income->value, TransactionType::Expense->value])
            ->where('booked_on', '>=', $period->from->toDateString())
            ->where('booked_on', '<', $period->to->addDay()->toDateString())
            ->get(['id', 'type', 'base_amount', 'booked_on']);

        /** @var array<string, array{income: Decimal, spent: Decimal}> $buckets */
        $buckets = [];

        foreach ($points as $point) {
            $buckets[$point['key']] = [
                'income' => Decimal::of('0'),
                'spent' => Decimal::of('0'),
            ];
        }

        foreach ($transactions as $transaction) {
            $key = $period->bucketKey($transaction->booked_on->toImmutable());

            if (! array_key_exists($key, $buckets)) {
                continue;
            }

            $amount = Decimal::of((string) $transaction->base_amount);
            $field = $transaction->type === TransactionType::Income ? 'income' : 'spent';
            $buckets[$key][$field] = $buckets[$key][$field]->add($amount);
        }

        $rows = [];

        foreach ($points as $point) {
            $bucket = $buckets[$point['key']];

            $rows[] = $this->pointRow($point, [
                'income' => $this->figure($bucket['income']->toString(MoneyConverter::SCALE), $display, $workspace),
                'spent' => $this->figure($bucket['spent']->toString(MoneyConverter::SCALE), $display, $workspace),
            ]);
        }

        return [
            'points' => $rows,
        ];
    }

    /**
     * Monthly income and spending averaged over the months of the chosen period.
     *
     * The window starts at the first month with income or spending, so months
     * before the workspace had any records do not count as zero. Budgets lists
     * every expense category that had a budget in those months, with what was
     * actually spent in it, averaged over the same months.
     *
     * @return array<string, mixed>
     */
    private function averages(Workspace $workspace, string $display, InsightsPeriod $period): array
    {
        $months = $this->averageMonths($workspace, $period);
        $first = $months[0];
        $last = $months[array_key_last($months)];
        $count = Decimal::of((string) count($months));

        $transactions = Transaction::query()
            ->whereBelongsTo($workspace)
            ->whereIn('type', [TransactionType::Income->value, TransactionType::Expense->value])
            ->where('booked_on', '>=', $first->start()->max($period->from)->toDateString())
            ->where('booked_on', '<', $last->endExclusive()->min($period->to->addDay())->toDateString())
            ->get(['type', 'category_id', 'base_amount']);

        $income = Decimal::of('0');
        $spent = Decimal::of('0');
        /** @var array<int, Decimal> $byCategory */
        $byCategory = [];

        foreach ($transactions as $transaction) {
            $amount = Decimal::of((string) $transaction->base_amount);

            if ($transaction->type === TransactionType::Income) {
                $income = $income->add($amount);

                continue;
            }

            $spent = $spent->add($amount);

            if ($transaction->category_id !== null) {
                $byCategory[$transaction->category_id] = ($byCategory[$transaction->category_id] ?? Decimal::of('0'))->add($amount);
            }
        }

        $budgeted = Category::query()
            ->whereBelongsTo($workspace)
            ->where('kind', CategoryKind::Expense)
            ->whereIn('id', CategoryBudget::query()
                ->select('category_id')
                ->whereIn('budget_month_id', BudgetMonth::query()
                    ->select('id')
                    ->whereBelongsTo($workspace)
                    ->where('month', '>=', $first->value())
                    ->where('month', '<=', $last->value())))
            ->ordered()
            ->get(['id', 'name', 'icon', 'color']);

        $average = fn (Decimal $total): array => $this->figure(
            $total->divide($count, MoneyConverter::SCALE)->toString(MoneyConverter::SCALE),
            $display,
            $workspace,
        );

        return [
            'from' => $this->month($first),
            'through' => $this->month($last),
            'months' => count($months),
            'income' => $average($income),
            'spent' => $average($spent),
            'budgets' => $budgeted->map(fn (Category $category): array => [
                'id' => $category->id,
                'name' => $category->name,
                'icon' => $category->icon,
                'color' => $category->color,
                'spent' => $average($byCategory[$category->id] ?? Decimal::of('0')),
            ])->values()->all(),
        ];
    }

    /**
     * The calendar months the period touches, trimmed to the recorded ones.
     *
     * The current month is left out while it is still running, so a
     * half-finished month does not pull the averages down, unless it is the
     * only month in the period. The months then start at the first one with
     * income or spending; with no records at all, every month is kept and
     * averages to zero.
     *
     * @return non-empty-list<CalendarMonth>
     */
    private function averageMonths(Workspace $workspace, InsightsPeriod $period): array
    {
        $months = [CalendarMonth::fromValue($period->from->format('Y-m'))];
        $current = CalendarMonth::current()->value();

        for ($cursor = $months[0]->next(); $cursor->start()->lessThanOrEqualTo($period->to); $cursor = $cursor->next()) {
            if ($cursor->value() !== $current) {
                $months[] = $cursor;
            }
        }

        $earliest = Transaction::query()
            ->whereBelongsTo($workspace)
            ->whereIn('type', [TransactionType::Income->value, TransactionType::Expense->value])
            ->where('booked_on', '>=', $period->from->toDateString())
            ->where('booked_on', '<', $months[array_key_last($months)]->endExclusive()->min($period->to->addDay())->toDateString())
            ->min('booked_on');

        if (! is_string($earliest)) {
            return $months;
        }

        $start = substr($earliest, 0, 7);
        $trimmed = array_values(array_filter(
            $months,
            fn (CalendarMonth $month): bool => $month->value() >= $start,
        ));

        return $trimmed === [] ? $months : $trimmed;
    }

    /**
     * @return array<string, mixed>
     */
    private function netWorth(Workspace $workspace, string $display, InsightsPeriod $period): array
    {
        $through = CalendarMonth::current();
        $today = CarbonImmutable::today()->toDateString();
        $points = $period->buckets();
        $dates = [];

        foreach ($points as $point) {
            $dates[$point['key']] = $point['end']->toDateString();
        }

        $comparison = $this->comparisonDate($through);
        $accounts = Account::query()
            ->whereBelongsTo($workspace)
            ->get(['id', 'currency', 'opening_balance', 'opening_balance_on']);
        $assets = Asset::query()
            ->whereBelongsTo($workspace)
            ->get(['id', 'currency', 'value', 'valued_on']);
        $snapshotDates = array_values(array_unique([...array_values($dates), $today, $comparison['date']]));

        $balances = $this->balances->forAccountsThrough($accounts, $snapshotDates);
        $assetBases = $this->assetBases($assets, $workspace);
        $loans = $this->loanProjections($workspace);
        $rows = [];

        foreach ($points as $point) {
            $date = $dates[$point['key']];
            $debt = $this->debtBase($loans, $date, $workspace);

            $rows[] = $this->pointRow($point, [
                'net_worth' => $this->figure(
                    Decimal::of($this->worthBase($accounts, $assetBases, $balances, $date, $workspace))
                        ->subtract(Decimal::of($debt))
                        ->toString(MoneyConverter::SCALE),
                    $display,
                    $workspace,
                ),
                'debt' => $this->figure($debt, $display, $workspace),
            ]);
        }

        $currentBase = Decimal::of($this->worthBase($accounts, $assetBases, $balances, $today, $workspace))
            ->subtract(Decimal::of($this->debtBase($loans, $today, $workspace)))
            ->toString(MoneyConverter::SCALE);
        $previousBase = Decimal::of($this->worthBase($accounts, $assetBases, $balances, $comparison['date'], $workspace))
            ->subtract(Decimal::of($this->debtBase($loans, $comparison['date'], $workspace)))
            ->toString(MoneyConverter::SCALE);

        return [
            'points' => $rows,
            'previous' => [
                'month' => $comparison['month']->label(),
                'day' => $comparison['day'],
                'balance' => $this->figure($previousBase, $display, $workspace),
                'percent' => $this->changePercent($currentBase, $previousBase),
            ],
        ];
    }

    /**
     * Same day number last month, or that month's last day when it is shorter.
     *
     * @return array{month: CalendarMonth, day: int, date: string}
     */
    private function comparisonDate(CalendarMonth $through): array
    {
        $previous = $through->previous();
        $day = min(CarbonImmutable::now()->day, $previous->start()->daysInMonth);

        return [
            'month' => $previous,
            'day' => $day,
            'date' => $previous->start()->addDays($day - 1)->toDateString(),
        ];
    }

    /**
     * @param  Collection<int, Account>  $accounts
     * @param  list<array{valued_on: string, base: string}>  $assets
     * @param  array<string, array<int, string>>  $balances
     */
    private function worthBase(Collection $accounts, array $assets, array $balances, string $date, Workspace $workspace): string
    {
        $total = Decimal::of('0');

        foreach ($accounts as $account) {
            $total = $total->add(Decimal::of($this->inBase(
                $balances[$date][$account->id],
                $account->currency,
                $workspace,
            )));
        }

        foreach ($assets as $asset) {
            if ($asset['valued_on'] > $date) {
                continue;
            }

            $total = $total->add(Decimal::of($asset['base']));
        }

        return $total->toString(MoneyConverter::SCALE);
    }

    /**
     * @return list<array{currency: string, projection: LoanProjection}>
     */
    private function loanProjections(Workspace $workspace): array
    {
        $loans = Loan::query()
            ->whereBelongsTo($workspace)
            ->with('events')
            ->get();
        $projections = [];

        foreach ($loans as $loan) {
            $projections[] = [
                'currency' => $loan->currency,
                'projection' => $this->schedule->for($loan),
            ];
        }

        return $projections;
    }

    /**
     * What is owed on all loans at the end of the date, in the base currency.
     *
     * @param  list<array{currency: string, projection: LoanProjection}>  $loans
     */
    private function debtBase(array $loans, string $date, Workspace $workspace): string
    {
        $total = Decimal::of('0');

        foreach ($loans as $loan) {
            $total = $total->add(Decimal::of($this->inBase(
                $loan['projection']->balanceOn($date),
                $loan['currency'],
                $workspace,
            )));
        }

        return $total->toString(MoneyConverter::SCALE);
    }

    /**
     * How far the current total has moved from the earlier one, as a whole percent.
     */
    private function changePercent(string $current, string $previous): ?int
    {
        $baseline = Decimal::of($previous);

        if ($baseline->isZero()) {
            return null;
        }

        if ($baseline->isNegative()) {
            $baseline = Decimal::of('0')->subtract($baseline);
        }

        return (int) Decimal::of($current)
            ->subtract(Decimal::of($previous))
            ->multiply(Decimal::of('100'))
            ->divide($baseline, 0)
            ->toString(0);
    }

    /**
     * @param  Collection<int, Asset>  $assets
     * @return list<array{valued_on: string, base: string}>
     */
    private function assetBases(Collection $assets, Workspace $workspace): array
    {
        $rows = [];

        foreach ($assets as $asset) {
            $value = Decimal::of((string) $asset->value)->toString(MoneyConverter::SCALE);

            $rows[] = [
                'valued_on' => $asset->valued_on->toDateString(),
                'base' => $this->inBase($value, $asset->currency, $workspace),
            ];
        }

        return $rows;
    }

    private function inBase(string $amount, string $currency, Workspace $workspace): string
    {
        if ($currency === $workspace->base_currency) {
            return Decimal::of($amount)->toString(MoneyConverter::SCALE);
        }

        return $this->converter->baseAmount($amount, $currency, $workspace);
    }

    /**
     * @param  array{key: string, label: string, short_label: string}  $point
     * @param  array<string, mixed>  $figures
     * @return array<string, mixed>
     */
    private function pointRow(array $point, array $figures): array
    {
        return [
            'value' => $point['key'],
            'label' => $point['label'],
            'short_label' => $point['short_label'],
            ...$figures,
        ];
    }

    /**
     * @return array{value: string, label: string}
     */
    private function month(CalendarMonth $month): array
    {
        return [
            'value' => $month->value(),
            'label' => $month->label(),
        ];
    }

    /**
     * @return array{
     *     amount: string,
     *     currency: string,
     *     formatted: string,
     *     original_amount: string|null,
     *     original_currency: string|null,
     *     original_formatted: string|null,
     *     negative: bool,
     *     base_amount: string
     * }
     */
    private function figure(string $baseAmount, string $display, Workspace $workspace): array
    {
        $normalized = Decimal::of($baseAmount)->toString(MoneyConverter::SCALE);
        $presented = $this->converter->present($normalized, $workspace->base_currency, $normalized, $display, $workspace);

        return [
            ...$presented->toArray(),
            'negative' => Decimal::of($presented->amount)->isNegative(),
            'base_amount' => $normalized,
        ];
    }
}
