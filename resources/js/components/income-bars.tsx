import { ArrowDownWideNarrow, ArrowUpWideNarrow } from 'lucide-react';
import { type ReactNode, useState } from 'react';
import { CategoryName } from '@/components/category-spending-bars';
import { AverageFigure } from '@/components/average-figure';
import { MoneyAmount } from '@/components/money-amount';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';
import type {
    InsightsIncomePersonRow,
    InsightsIncomeRow,
} from '@/types/insights';
import type { OverviewFigure } from '@/types/overview';

type IncomeGrouping = 'category' | 'person';

type IncomeOrder = 'highest' | 'lowest';

const groupings: {
    value: IncomeGrouping;
    label: string;
    description: string;
    list: string;
}[] = [
    {
        value: 'category',
        label: 'Category',
        description:
            "Average income per month, and each category's share of all income.",
        list: 'Average monthly income by category',
    },
    {
        value: 'person',
        label: 'Person',
        description:
            'Average income per month for each person, and how it splits across categories.',
        list: 'Average monthly income by person',
    },
];

function ordered<T extends { name: string; earned: OverviewFigure }>(
    rows: T[],
    order: IncomeOrder,
): T[] {
    return rows
        .filter((row) => Number(row.earned.base_amount) > 0)
        .sort((left, right) => {
            const byEarned =
                Number(left.earned.base_amount) -
                Number(right.earned.base_amount);
            const directed = order === 'lowest' ? byEarned : -byEarned;

            if (directed !== 0) {
                return directed;
            }

            return left.name.localeCompare(right.name);
        });
}

export function IncomeBars({
    average,
    months,
    from,
    through,
    categories,
    people,
    className,
    'data-test': dataTest,
}: {
    average: OverviewFigure;
    months: number;
    from: string;
    through: string;
    categories: InsightsIncomeRow[];
    people: InsightsIncomePersonRow[];
    className?: string;
    'data-test'?: string;
}) {
    const [grouping, setGrouping] = useState<IncomeGrouping>('category');
    const [order, setOrder] = useState<IncomeOrder>('highest');
    const current =
        groupings.find((item) => item.value === grouping) ?? groupings[0];
    const categoryBars = ordered(categories, order);
    const personBars = ordered(people, order);
    const isEmpty =
        grouping === 'category'
            ? categoryBars.length === 0
            : personBars.length === 0;

    return (
        <section
            className={cn(
                'flex flex-col gap-4 rounded-xl border border-sidebar-border/70 bg-card p-4 dark:border-sidebar-border',
                className,
            )}
            data-test={dataTest}
        >
            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div className="flex flex-col gap-1">
                    <h2 className="font-medium">Income per {grouping}</h2>
                    <p className="text-sm text-muted-foreground">
                        {current.description}
                    </p>
                </div>
                <div className="flex items-center gap-2">
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        size="sm"
                        value={grouping}
                        aria-label="Group income by"
                        onValueChange={(next) => {
                            if (next === 'category' || next === 'person') {
                                setGrouping(next);
                            }
                        }}
                    >
                        {groupings.map((item) => (
                            <ToggleGroupItem
                                key={item.value}
                                value={item.value}
                                data-test={`income-by-${item.value}`}
                            >
                                {item.label}
                            </ToggleGroupItem>
                        ))}
                    </ToggleGroup>
                    <Button
                        type="button"
                        variant="ghost"
                        onClick={() =>
                            setOrder((value) =>
                                value === 'highest' ? 'lowest' : 'highest',
                            )
                        }
                        aria-pressed={order === 'lowest'}
                        data-test="income-order"
                    >
                        {order === 'highest' ? (
                            <ArrowDownWideNarrow data-icon="inline-start" />
                        ) : (
                            <ArrowUpWideNarrow data-icon="inline-start" />
                        )}
                        {order === 'highest' ? 'Highest first' : 'Lowest first'}
                    </Button>
                </div>
            </div>
            <AverageFigure
                label="Average income"
                figure={average}
                months={months}
                from={from}
                through={through}
                data-test="income-average"
            />
            {isEmpty ? (
                <p className="text-sm text-muted-foreground">
                    No income in this period.
                </p>
            ) : grouping === 'category' ? (
                <ul
                    className="flex max-h-80 flex-col gap-4 overflow-y-auto pr-4"
                    aria-label={current.list}
                >
                    {categoryBars.map((row) => (
                        <ShareBar
                            key={row.id ?? 'none'}
                            title={<CategoryName row={row} />}
                            earned={row.earned}
                            share={row.share}
                            data-test="income-bar"
                        />
                    ))}
                </ul>
            ) : (
                <ul
                    className="flex max-h-[32rem] flex-col gap-6 overflow-y-auto pr-4"
                    aria-label={current.list}
                >
                    {personBars.map((person) => (
                        <PersonIncome
                            key={person.id ?? 'none'}
                            person={person}
                            order={order}
                        />
                    ))}
                </ul>
            )}
        </section>
    );
}

function PersonIncome({
    person,
    order,
}: {
    person: InsightsIncomePersonRow;
    order: IncomeOrder;
}) {
    const getInitials = useInitials();

    return (
        <li className="flex flex-col gap-3" data-test="income-person">
            <ShareBar
                as="div"
                title={
                    <span className="flex items-center gap-2 font-medium">
                        <Avatar className="size-6 rounded-full">
                            <AvatarFallback className="bg-muted text-[10px] font-medium">
                                {person.id === null
                                    ? '?'
                                    : getInitials(person.name)}
                            </AvatarFallback>
                        </Avatar>
                        <span
                            className={cn(
                                person.id === null && 'text-muted-foreground',
                            )}
                        >
                            {person.name}
                        </span>
                    </span>
                }
                earned={person.earned}
                share={person.share}
            />
            <ul
                className="ml-3 flex flex-col gap-3 border-l pl-5"
                aria-label={`${person.name}'s income by category`}
            >
                {ordered(person.categories, order).map((row) => (
                    <ShareBar
                        key={row.id ?? 'none'}
                        title={<CategoryName row={row} />}
                        earned={row.earned}
                        share={row.share}
                        size="sm"
                        data-test="income-person-category"
                    />
                ))}
            </ul>
        </li>
    );
}

function ShareBar({
    as: Element = 'li',
    title,
    earned,
    share,
    size = 'default',
    'data-test': dataTest,
}: {
    as?: 'li' | 'div';
    title: ReactNode;
    earned: OverviewFigure;
    share: number;
    size?: 'default' | 'sm';
    'data-test'?: string;
}) {
    return (
        <Element
            className={cn(
                'flex flex-col',
                size === 'sm' ? 'gap-1.5 text-sm' : 'gap-2',
            )}
            data-test={dataTest}
        >
            <div className="flex items-start justify-between gap-3">
                {title}
                <span className="flex items-center gap-2">
                    <MoneyAmount
                        formatted={earned.formatted}
                        originalFormatted={earned.original_formatted}
                        className="font-medium tabular-nums"
                    />
                    <Badge
                        variant={size === 'sm' ? 'outline' : 'success'}
                        data-test="income-share"
                    >
                        {share}%
                    </Badge>
                </span>
            </div>
            <div
                className={cn(
                    'overflow-hidden rounded-full bg-background',
                    size === 'sm' ? 'h-1.5' : 'h-2',
                )}
            >
                <div
                    className={cn(
                        'h-full rounded-full',
                        size === 'sm' ? 'bg-success/60' : 'bg-success',
                    )}
                    style={{ width: `${share}%` }}
                />
            </div>
        </Element>
    );
}
