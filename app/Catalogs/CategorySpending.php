<?php

namespace App\Catalogs;

use App\Models\Category;
use App\Models\Workspace;
use App\Money\Decimal;
use App\Money\MoneyConverter;
use Illuminate\Support\Collection;

/**
 * Spending per expense category against its budget, one row per category.
 *
 * Shared by the overview, which compares one month, and insights, which
 * compares a whole period. Archived categories only show when they had
 * spending or a budget. Spending without a category gets its own row last.
 */
class CategorySpending
{
    public function __construct(private MoneyConverter $converter) {}

    /**
     * @param  Collection<int, Category>  $categories
     * @param  array<int|string, string>  $spent  base amounts keyed by category id, or 'none'
     * @param  array<int, string>  $budgets  base amounts keyed by category id
     * @return list<array<string, mixed>>
     */
    public function rows(Collection $categories, array $spent, array $budgets, string $display, Workspace $workspace): array
    {
        $rows = [];

        foreach ($this->visible($categories, $spent, $budgets) as $category) {
            $rows[] = $this->row(
                $category->id,
                $category->name,
                $category->description,
                $category->icon,
                $category->color,
                $category->archived_at !== null,
                $spent[$category->id] ?? '0.00',
                $budgets[$category->id] ?? '0.00',
                $display,
                $workspace,
            );
        }

        if (isset($spent['none'])) {
            $rows[] = $this->row(null, 'Uncategorised', null, null, null, false, $spent['none'], '0.00', $display, $workspace);
        }

        return $rows;
    }

    /**
     * Spent as a whole percent of the budget, or null without a budget.
     */
    public static function percent(string $spent, string $budget): ?int
    {
        $budgetAmount = Decimal::of($budget);

        if ($budgetAmount->isZero()) {
            return null;
        }

        return (int) Decimal::of($spent)
            ->multiply(Decimal::of('100'))
            ->divide($budgetAmount, 0)
            ->toString(0);
    }

    /**
     * @param  Collection<int, Category>  $categories
     * @param  array<int|string, string>  $spent
     * @param  array<int, string>  $budgets
     * @return Collection<int, Category>
     */
    private function visible(Collection $categories, array $spent, array $budgets): Collection
    {
        return $categories
            ->filter(fn (Category $category): bool => $category->archived_at === null
                || array_key_exists($category->id, $spent)
                || array_key_exists($category->id, $budgets))
            ->sortBy(fn (Category $category): array => [
                $category->archived_at === null ? 0 : 1,
                $category->position,
                $category->id,
            ])
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function row(
        ?int $id,
        string $name,
        ?string $description,
        ?string $icon,
        ?string $color,
        bool $archived,
        string $spent,
        string $budget,
        string $display,
        Workspace $workspace,
    ): array {
        $difference = Decimal::of($spent)->subtract(Decimal::of($budget));
        $standing = match (true) {
            $difference->isZero() => ['status' => 'on', 'label' => 'On budget'],
            $difference->isNegative() => ['status' => 'under', 'label' => 'Under budget'],
            default => ['status' => 'over', 'label' => 'Over budget'],
        };

        return [
            'id' => $id,
            'name' => $name,
            'icon' => $icon,
            'color' => $color,
            'description' => $description,
            'archived' => $archived,
            'spent' => $this->figure($spent, $display, $workspace),
            'budget' => $this->figure($budget, $display, $workspace),
            'difference' => $this->figure($difference->toString(MoneyConverter::SCALE), $display, $workspace),
            'left' => $this->figure(Decimal::of($budget)->subtract(Decimal::of($spent))->toString(MoneyConverter::SCALE), $display, $workspace),
            'status' => $standing['status'],
            'status_label' => $standing['label'],
            'budget_percent' => self::percent($spent, $budget),
        ];
    }

    /**
     * @return array<string, mixed>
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
