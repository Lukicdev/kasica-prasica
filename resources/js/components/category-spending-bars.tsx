import { Link } from '@inertiajs/react';
import { ArrowDownWideNarrow, ArrowUpWideNarrow } from 'lucide-react';
import { type ReactNode, useState } from 'react';
import { EntityIcon } from '@/components/entity-icon';
import { MoneyAmount } from '@/components/money-amount';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { edit as editCategory } from '@/routes/categories';
import type { OverviewExpenseRow } from '@/types/overview';

function barWidth(row: OverviewExpenseRow): number {
    const spent = Number(row.spent.base_amount);
    const budget = Number(row.budget.base_amount);

    if (!Number.isFinite(spent) || spent <= 0) {
        return 0;
    }

    if (!Number.isFinite(budget) || budget <= 0) {
        return 100;
    }

    return Math.min(100, (spent / budget) * 100);
}

function barTone(row: OverviewExpenseRow): 'over' | 'near' | 'under' {
    if (row.status === 'over') {
        return 'over';
    }

    if (row.budget_percent !== null && row.budget_percent >= 80) {
        return 'near';
    }

    return 'under';
}

export const barFill = {
    over: 'bg-destructive',
    near: 'bg-primary',
    under: 'bg-success',
} as const;

const barText = {
    over: 'text-destructive',
    near: 'text-primary',
    under: 'text-success',
} as const;

export const barBadge = {
    over: 'destructive',
    near: 'default',
    under: 'success',
} as const;

type SpendingOrder = 'highest' | 'lowest';

export function CategorySpendingBars({
    rows,
    title = 'Spending by category',
    label,
    empty,
    description,
    summary,
    className,
    'data-test': dataTest,
}: {
    rows: OverviewExpenseRow[];
    summary?: ReactNode;
    title?: string;
    label: string;
    empty: string;
    description?: string;
    className?: string;
    'data-test'?: string;
}) {
    const [order, setOrder] = useState<SpendingOrder>('highest');
    const bars = rows
        .filter(
            (row) =>
                row.spent.base_amount !== '0.00' ||
                row.budget.base_amount !== '0.00',
        )
        .sort((left, right) => {
            const bySpent =
                Number(left.spent.base_amount) -
                Number(right.spent.base_amount);
            const directed = order === 'lowest' ? bySpent : -bySpent;

            if (directed !== 0) {
                return directed;
            }

            return left.name.localeCompare(right.name);
        });

    return (
        <section
            className={cn(
                'flex flex-col gap-4 rounded-xl border border-sidebar-border/70 bg-card p-4 dark:border-sidebar-border',
                className,
            )}
            data-test={dataTest}
        >
            <div className="flex items-center justify-between gap-3">
                <div className="flex flex-col gap-1">
                    <h2 className="font-medium">{title}</h2>
                    {description ? (
                        <p className="text-sm text-muted-foreground">
                            {description}
                        </p>
                    ) : null}
                </div>
                <Button
                    type="button"
                    variant="ghost"
                    onClick={() =>
                        setOrder((current) =>
                            current === 'highest' ? 'lowest' : 'highest',
                        )
                    }
                    aria-pressed={order === 'lowest'}
                    data-test="spending-order"
                >
                    {order === 'highest' ? (
                        <ArrowDownWideNarrow data-icon="inline-start" />
                    ) : (
                        <ArrowUpWideNarrow data-icon="inline-start" />
                    )}
                    {order === 'highest' ? 'Highest first' : 'Lowest first'}
                </Button>
            </div>
            {summary}
            {bars.length === 0 ? (
                <p className="text-sm text-muted-foreground">{empty}</p>
            ) : (
                <ul
                    className="flex max-h-80 flex-col gap-4 overflow-y-auto pr-4"
                    aria-label={label}
                >
                    {bars.map((row) => {
                        const tone = barTone(row);

                        return (
                            <li
                                key={row.id ?? row.name}
                                className="flex flex-col gap-2"
                                data-test="spending-bar"
                            >
                                <div className="flex items-start justify-between gap-3">
                                    <CategoryName row={row} />
                                    <span className="flex flex-col items-end gap-1">
                                        <span className="flex items-center gap-2">
                                            <span className="flex flex-col items-end font-medium tabular-nums">
                                                <MoneyAmount
                                                    formatted={
                                                        row.spent.formatted
                                                    }
                                                    originalFormatted={
                                                        row.spent
                                                            .original_formatted
                                                    }
                                                />
                                                {row.budget_percent ===
                                                null ? null : (
                                                    <span
                                                        className={cn(
                                                            'text-xs',
                                                            row.status ===
                                                                'over'
                                                                ? 'text-destructive'
                                                                : 'text-muted-foreground',
                                                        )}
                                                        data-test="category-left"
                                                    >
                                                        {row.status === 'over'
                                                            ? `${row.difference.formatted} over`
                                                            : `${row.left.formatted} left`}
                                                    </span>
                                                )}
                                            </span>
                                            {row.budget_percent === null ? (
                                                <Badge variant="destructive">
                                                    No budget
                                                </Badge>
                                            ) : (
                                                <Badge
                                                    variant={barBadge[tone]}
                                                    data-test="budget-percent"
                                                >
                                                    {row.budget_percent}%
                                                </Badge>
                                            )}
                                        </span>
                                    </span>
                                </div>
                                <div className="flex items-center gap-3">
                                    <div className="h-2 flex-1 overflow-hidden rounded-full bg-background">
                                        <div
                                            className={cn(
                                                'h-full rounded-full',
                                                barFill[tone],
                                            )}
                                            style={{
                                                width: `${barWidth(row)}%`,
                                            }}
                                        />
                                    </div>
                                    <span
                                        className={cn(
                                            'shrink-0 text-xs font-medium tabular-nums',
                                            barText[tone],
                                        )}
                                    >
                                        of {row.budget.formatted}
                                    </span>
                                </div>
                            </li>
                        );
                    })}
                </ul>
            )}
        </section>
    );
}

export function CategoryName({
    row,
}: {
    row: {
        id: number | null;
        name: string;
        icon: string | null;
        color: string | null;
        archived: boolean;
    };
}) {
    return (
        <span className="flex flex-wrap items-center gap-2">
            <EntityIcon name={row.icon} color={row.color} />
            {row.id === null ? (
                <span>{row.name}</span>
            ) : (
                <Link
                    href={editCategory(row.id)}
                    className="underline-offset-4 hover:underline"
                    data-test="open-category"
                >
                    {row.name}
                </Link>
            )}
            {row.archived ? <Badge variant="outline">Archived</Badge> : null}
        </span>
    );
}
