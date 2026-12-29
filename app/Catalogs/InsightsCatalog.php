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
 * Income per category and per person is averaged per month like spending,
 * over the same months, alongside each one's share of all income.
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
        private CategorySpending $categorySpending,
        private MoneyMap $moneyMap,
    ) {}

    /**
     * @return array{
     *     period: array<string, mixed>,
     *     trends: array<string, mixed>,
     *     averages: array<string, mixed>,
     *     money_map: array<string, mixed>,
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
            'money_map' => $this->moneyMap->for($workspace, $display, $period),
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
        $income = Decimal::of('0');
        $spent = Decimal::of('0');

        foreach ($points as $point) {
            $bucket = $buckets[$point['key']];
            $income = $income->add($bucket['income']);
            $spent = $spent->add($bucket['spent']);

            $rows[] = $this->pointRow($point, [
                'income' => $this->figure($bucket['income']->toString(MoneyConverter::SCALE), $display, $workspace),
                'spent' => $this->figure($bucket['spent']->toString(MoneyConverter::SCALE), $display, $workspace),
            ]);
        }

        $net = $income->subtract($spent);
        $days = (int) $period->from->diffInDays($period->to) + 1;
        $before = $this->totals($workspace, $period->from->subDays($days), $period->from);
        $change = $net->subtract($before['income']->subtract($before['spent']));
        $money = fn (Decimal $amount): array => $this->figure($amount->toString(MoneyConverter::SCALE), $display, $workspace);

        return [
            'points' => $rows,
            'summary' => [
                'net' => $money($net),
                'income' => $money($income),
                'spent' => $money($spent),
                'change' => $money($change),
            ],
        ];
    }

    /**
     * Income and spending booked from the first day up to, not including, the last.
     *
     * @return array{income: Decimal, spent: Decimal}
     */
    private function totals(Workspace $workspace, CarbonImmutable $from, CarbonImmutable $until): array
    {
        $sums = Transaction::query()
            ->whereBelongsTo($workspace)
            ->whereIn('type', [TransactionType::Income->value, TransactionType::Expense->value])
            ->where('booked_on', '>=', $from->toDateString())
            ->where('booked_on', '<', $until->toDateString())
            ->get(['type', 'base_amount']);
        $totals = ['income' => Decimal::of('0'), 'spent' => Decimal::of('0')];

        foreach ($sums as $transaction) {
            $field = $transaction->type === TransactionType::Income ? 'income' : 'spent';
            $totals[$field] = $totals[$field]->add(Decimal::of((string) $transaction->base_amount));
        }

        return $totals;
    }

    /**
     * Monthly spending per category averaged over the months of the chosen period.
     *
     * The window starts at the first month with income or spending, so months
     * before the workspace had any records do not count as zero. Categories
     * compare each expense category's average monthly spending with its
     * average budget, taken over the months that had a budget for it, so
     * months before budgeting started do not count as a zero budget.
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
            ->get(['type', 'category_id', 'person_id', 'base_amount']);

        /** @var array<int|string, Decimal> $spentByCategory */
        $spentByCategory = [];
        /** @var array<int|string, Decimal> $earnedByCategory */
        $earnedByCategory = [];
        /** @var array<int|string, array<int|string, Decimal>> $earnedByPerson */
        $earnedByPerson = [];

        foreach ($transactions as $transaction) {
            $key = $transaction->category_id ?? 'none';
            $amount = Decimal::of((string) $transaction->base_amount);

            if ($transaction->type === TransactionType::Income) {
                $earnedByCategory[$key] = ($earnedByCategory[$key] ?? Decimal::of('0'))->add($amount);
                $person = $transaction->person_id ?? 'none';
                $earnedByPerson[$person][$key] = ($earnedByPerson[$person][$key] ?? Decimal::of('0'))->add($amount);
            } else {
                $spentByCategory[$key] = ($spentByCategory[$key] ?? Decimal::of('0'))->add($amount);
            }
        }

        /** @var array<int, Decimal> $budgets */
        $budgets = [];
        /** @var array<int, int> $budgetedMonths */
        $budgetedMonths = [];
        $lines = CategoryBudget::query()
            ->whereIn('budget_month_id', BudgetMonth::query()
                ->select('id')
                ->whereBelongsTo($workspace)
                ->where('month', '>=', $first->value())
                ->where('month', '<=', $last->value()))
            ->get(['category_id', 'amount']);

        foreach ($lines as $line) {
            $budgets[$line->category_id] = ($budgets[$line->category_id] ?? Decimal::of('0'))->add(Decimal::of((string) $line->amount));
            $budgetedMonths[$line->category_id] = ($budgetedMonths[$line->category_id] ?? 0) + 1;
        }

        $averageBudgets = [];

        foreach ($budgets as $categoryId => $total) {
            $averageBudgets[$categoryId] = $total
                ->divide(Decimal::of((string) $budgetedMonths[$categoryId]), MoneyConverter::SCALE)
                ->toString(MoneyConverter::SCALE);
        }

        $incomeCategories = Category::query()
            ->whereBelongsTo($workspace)
            ->whereIn('id', array_filter(array_keys($earnedByCategory), is_int(...)))
            ->ordered()
            ->get();
        $perMonth = fn (Decimal $total): string => $total->divide($count, MoneyConverter::SCALE)->toString(MoneyConverter::SCALE);

        return [
            'from' => $this->month($first),
            'through' => $this->month($last),
            'months' => count($months),
            'categories' => $this->categorySpending->rows(
                Category::query()
                    ->whereBelongsTo($workspace)
                    ->where('kind', CategoryKind::Expense)
                    ->ordered()
                    ->get(),
                array_map($perMonth, $spentByCategory),
                $averageBudgets,
                $display,
                $workspace,
            ),
            'spent' => $this->figure($perMonth($this->sum($spentByCategory)), $display, $workspace),
            'income' => $this->figure($perMonth($this->sum($earnedByCategory)), $display, $workspace),
            'income_categories' => $this->incomeByCategory(
                array_map($perMonth, $earnedByCategory),
                $incomeCategories,
                $display,
                $workspace,
            ),
            'income_people' => $this->incomeByPerson(
                array_map(fn (array $categories): array => array_map($perMonth, $categories), $earnedByPerson),
                $incomeCategories,
                $display,
                $workspace,
            ),
        ];
    }

    /**
     * @param  array<int|string, Decimal>  $amounts
     */
    private function sum(array $amounts): Decimal
    {
        return array_reduce($amounts, fn (Decimal $total, Decimal $amount): Decimal => $total->add($amount), Decimal::of('0'));
    }

    /**
     * Average monthly income per income category, with its share of all income.
     *
     * Only categories with income show, so archived ones appear while they
     * still earned something. Income without a category gets its own row last.
     *
     * @param  array<int|string, string>  $earned  base amounts keyed by category id, or 'none'
     * @param  Collection<int, Category>  $categories  every category with income, in order
     * @return list<array<string, mixed>>
     */
    private function incomeByCategory(array $earned, Collection $categories, string $display, Workspace $workspace): array
    {
        $rows = [];

        foreach ($categories as $category) {
            if (! isset($earned[$category->id])) {
                continue;
            }

            $rows[] = [
                'id' => $category->id,
                'name' => $category->name,
                'icon' => $category->icon,
                'color' => $category->color,
                'archived' => $category->archived_at !== null,
                'amount' => $earned[$category->id],
            ];
        }

        if (isset($earned['none'])) {
            $rows[] = ['id' => null, 'name' => 'Uncategorised', 'icon' => null, 'color' => null, 'archived' => false, 'amount' => $earned['none']];
        }

        return $this->incomeShares($rows, $display, $workspace);
    }

    /**
     * Average monthly income per workspace member, with their share of all
     * income, and their own income per category, each with its share of
     * that person's income. Income recorded without a person gets its own
     * row last.
     *
     * @param  array<int|string, array<int|string, string>>  $earned  base amounts keyed by user id, or 'none', then by category id, or 'none'
     * @param  Collection<int, Category>  $categories  every category with income, in order
     * @return list<array<string, mixed>>
     */
    private function incomeByPerson(array $earned, Collection $categories, string $display, Workspace $workspace): array
    {
        $people = User::query()
            ->whereBelongsTo($workspace)
            ->whereIn('id', array_filter(array_keys($earned), is_int(...)))
            ->orderBy('name')
            ->get(['id', 'name']);
        $row = fn (?int $id, string $name, array $byCategory): array => [
            'id' => $id,
            'name' => $name,
            'amount' => array_reduce(
                $byCategory,
                fn (Decimal $total, string $amount): Decimal => $total->add(Decimal::of($amount)),
                Decimal::of('0'),
            )->toString(MoneyConverter::SCALE),
            'categories' => $this->incomeByCategory($byCategory, $categories, $display, $workspace),
        ];
        $rows = [];

        foreach ($people as $person) {
            $rows[] = $row($person->id, $person->name, $earned[$person->id]);
        }

        if (isset($earned['none'])) {
            $rows[] = $row(null, 'Unassigned', $earned['none']);
        }

        return $this->incomeShares($rows, $display, $workspace);
    }

    /**
     * Turns each row's amount into a figure and its whole-percent share of
     * the rows' total.
     *
     * @param  list<array<string, mixed>&array{amount: string}>  $rows
     * @return list<array<string, mixed>>
     */
    private function incomeShares(array $rows, string $display, Workspace $workspace): array
    {
        $total = Decimal::of('0');

        foreach ($rows as $row) {
            $total = $total->add(Decimal::of($row['amount']));
        }

        return array_map(function (array $row) use ($total, $display, $workspace): array {
            $amount = $row['amount'];
            unset($row['amount']);

            return [
                ...$row,
                'earned' => $this->figure($amount, $display, $workspace),
                'share' => $total->isZero() ? 0 : (int) Decimal::of($amount)
                    ->multiply(Decimal::of('100'))
                    ->divide($total, 0)
                    ->toString(0),
            ];
        }, $rows);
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
        $endDate = $period->to->toDateString();
        $startDate = $period->from->subDay()->toDateString();
        $accounts = Account::query()
            ->whereBelongsTo($workspace)
            ->get(['id', 'currency', 'opening_balance', 'opening_balance_on']);
        $assets = Asset::query()
            ->whereBelongsTo($workspace)
            ->get(['id', 'currency', 'value', 'valued_on']);
        $snapshotDates = array_values(array_unique([...array_values($dates), $today, $comparison['date'], $endDate, $startDate]));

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

        $endWorth = $this->worthBase($accounts, $assetBases, $balances, $endDate, $workspace);
        $endDebt = $this->debtBase($loans, $endDate, $workspace);
        $endBase = Decimal::of($endWorth)->subtract(Decimal::of($endDebt))->toString(MoneyConverter::SCALE);
        $startBase = Decimal::of($this->worthBase($accounts, $assetBases, $balances, $startDate, $workspace))
            ->subtract(Decimal::of($this->debtBase($loans, $startDate, $workspace)))
            ->toString(MoneyConverter::SCALE);

        return [
            'points' => $rows,
            'summary' => [
                'net_worth' => $this->figure($endBase, $display, $workspace),
                'change' => $this->figure(
                    Decimal::of($endBase)->subtract(Decimal::of($startBase))->toString(MoneyConverter::SCALE),
                    $display,
                    $workspace,
                ),
                'percent' => $this->changePercent($endBase, $startBase, 1),
                'assets' => $this->figure($endWorth, $display, $workspace),
                'liabilities' => $this->figure($endDebt, $display, $workspace),
            ],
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
     * How far the current total has moved from the earlier one, as a percent
     * rounded to the given number of decimals.
     */
    private function changePercent(string $current, string $previous, int $decimals = 0): int|float|null
    {
        $baseline = Decimal::of($previous);

        if ($baseline->isZero()) {
            return null;
        }

        if ($baseline->isNegative()) {
            $baseline = Decimal::of('0')->subtract($baseline);
        }

        $percent = Decimal::of($current)
            ->subtract(Decimal::of($previous))
            ->multiply(Decimal::of('100'))
            ->divide($baseline, $decimals)
            ->toString($decimals);

        return $decimals === 0 ? (int) $percent : (float) $percent;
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
