<?php

namespace App\Catalogs;

use App\Enums\TransactionType;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\Workspace;
use App\Money\Decimal;
use App\Money\MoneyConverter;
use App\Support\InsightsPeriod;

/**
 * Where money came from and where it went over the chosen period.
 *
 * Both sides always add up to the same total. Income left unspent is a use of
 * its own, and spending beyond income is covered by a shortfall source. An
 * expense category refunded more than it spent brings money in, so it is
 * listed as a source. Transfers between accounts are left out.
 */
class MoneyMap
{
    public function __construct(private MoneyConverter $converter) {}

    /**
     * @return array{total: array<string, mixed>, sources: list<array<string, mixed>>, uses: list<array<string, mixed>>}
     */
    public function for(Workspace $workspace, string $display, InsightsPeriod $period): array
    {
        $transactions = Transaction::query()
            ->whereBelongsTo($workspace)
            ->whereIn('type', [TransactionType::Income->value, TransactionType::Expense->value])
            ->where('booked_on', '>=', $period->from->toDateString())
            ->where('booked_on', '<', $period->to->addDay()->toDateString())
            ->get(['type', 'category_id', 'base_amount']);
        $zero = Decimal::of('0');
        /** @var array<int|string, Decimal> $earned */
        $earned = [];
        /** @var array<int|string, Decimal> $spent */
        $spent = [];

        foreach ($transactions as $transaction) {
            $key = $transaction->category_id ?? 'none';
            $amount = Decimal::of((string) $transaction->base_amount);

            if ($transaction->type === TransactionType::Income) {
                $earned[$key] = ($earned[$key] ?? $zero)->add($amount);
            } else {
                $spent[$key] = ($spent[$key] ?? $zero)->add($amount);
            }
        }

        $categories = Category::query()
            ->whereBelongsTo($workspace)
            ->whereIn('id', array_filter([...array_keys($earned), ...array_keys($spent)], is_int(...)))
            ->get()
            ->keyBy('id');
        $entry = function (string $kind, int|string $key, Decimal $amount) use ($categories): array {
            $category = $categories->get($key);
            $name = $category->name ?? 'Uncategorised';

            return [
                'key' => "{$kind}-{$key}",
                'kind' => $kind,
                'name' => $kind === 'refund' ? "{$name} refunds" : $name,
                'color' => $category?->color,
                'amount' => $amount,
            ];
        };
        $sources = [];
        $uses = [];

        foreach ($earned as $key => $amount) {
            $sources[] = $entry('income', $key, $amount);
        }

        foreach ($spent as $key => $amount) {
            if ($amount->isNegative()) {
                $sources[] = $entry('refund', $key, $zero->subtract($amount));
            } elseif (! $amount->isZero()) {
                $uses[] = $entry('expense', $key, $amount);
            }
        }

        $sources = $this->largestFirst($sources);
        $uses = $this->largestFirst($uses);
        $in = $this->sum($sources);
        $left = $in->subtract($this->sum($uses));

        if ($left->isNegative()) {
            $shortfall = $zero->subtract($left);
            $in = $in->add($shortfall);
            $sources[] = ['key' => 'shortfall', 'kind' => 'shortfall', 'name' => 'Shortfall', 'color' => null, 'amount' => $shortfall];
        } elseif (! $left->isZero()) {
            $uses[] = ['key' => 'left-over', 'kind' => 'left_over', 'name' => 'Left over', 'color' => null, 'amount' => $left];
        }

        return [
            'total' => $this->figure($in, $display, $workspace),
            'sources' => $this->rows($sources, $in, $display, $workspace),
            'uses' => $this->rows($uses, $in, $display, $workspace),
        ];
    }

    /**
     * Each entry with its amount as a figure and its whole-percent share of the total.
     *
     * @param  list<array{key: string, kind: string, name: string, color: string|null, amount: Decimal}>  $entries
     * @return list<array<string, mixed>>
     */
    private function rows(array $entries, Decimal $total, string $display, Workspace $workspace): array
    {
        return array_map(fn (array $row): array => [
            ...$row,
            'amount' => $this->figure($row['amount'], $display, $workspace),
            'share' => (int) $row['amount']->multiply(Decimal::of('100'))->divide($total, 0)->toString(0),
        ], $entries);
    }

    /**
     * @param  list<array{key: string, kind: string, name: string, color: string|null, amount: Decimal}>  $entries
     * @return list<array{key: string, kind: string, name: string, color: string|null, amount: Decimal}>
     */
    private function largestFirst(array $entries): array
    {
        usort($entries, function (array $left, array $right): int {
            $difference = $right['amount']->subtract($left['amount']);

            return match (true) {
                $difference->isZero() => strcmp($left['name'], $right['name']),
                $difference->isNegative() => -1,
                default => 1,
            };
        });

        return $entries;
    }

    /**
     * @param  list<array{key: string, kind: string, name: string, color: string|null, amount: Decimal}>  $entries
     */
    private function sum(array $entries): Decimal
    {
        return array_reduce($entries, fn (Decimal $total, array $row): Decimal => $total->add($row['amount']), Decimal::of('0'));
    }

    /**
     * @return array<string, mixed>
     */
    private function figure(Decimal $amount, string $display, Workspace $workspace): array
    {
        $normalized = $amount->toString(MoneyConverter::SCALE);
        $presented = $this->converter->present($normalized, $workspace->base_currency, $normalized, $display, $workspace);

        return [
            ...$presented->toArray(),
            'negative' => Decimal::of($presented->amount)->isNegative(),
            'base_amount' => $normalized,
        ];
    }
}
