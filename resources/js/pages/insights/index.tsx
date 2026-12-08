import { Head } from '@inertiajs/react';
import { type ComponentProps, type ReactNode } from 'react';
import {
    Bar,
    BarChart,
    CartesianGrid,
    Line,
    LineChart,
    XAxis,
    YAxis,
} from 'recharts';
import { CategoryLabel } from '@/components/category-label';
import { InsightsPeriodBar } from '@/components/insights-period-bar';
import { MoneyAmount } from '@/components/money-amount';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    ChartContainer,
    ChartLegend,
    ChartLegendContent,
    ChartTooltip,
    ChartTooltipContent,
    type ChartConfig,
} from '@/components/ui/chart';
import { cn } from '@/lib/utils';
import { index as insights } from '@/routes/insights';
import type {
    InsightsAverages,
    InsightsNetWorth,
    InsightsNetWorthPoint,
    InsightsPeriod,
    InsightsTrendPoint,
    InsightsTrends,
} from '@/types/insights';
import type { OverviewFigure } from '@/types/overview';

const chartConfig = {
    income: {
        label: 'Income',
        color: 'var(--chart-1)',
    },
    spent: {
        label: 'Spending',
        color: 'var(--chart-2)',
    },
} satisfies ChartConfig;

const netWorthChartConfig = {
    netWorth: {
        label: 'Net worth',
        color: 'var(--chart-1)',
    },
} satisfies ChartConfig;

export default function Insights({
    period,
    trends,
    averages,
    net_worth,
}: {
    period: InsightsPeriod;
    trends: InsightsTrends;
    averages: InsightsAverages;
    net_worth: InsightsNetWorth;
}) {
    return (
        <>
            <Head title="Insights" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <section className="flex flex-col gap-4 rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                    <div className="flex flex-col gap-1">
                        <h1 className="text-lg font-semibold tracking-tight">
                            Insights
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Income, spending, and net worth for the chosen
                            period, in the display currency from the header.
                        </p>
                    </div>
                    <InsightsPeriodBar period={period} />
                </section>
                <Card data-test="trends">
                    <CardHeader>
                        <CardTitle>Income and spending</CardTitle>
                        <CardDescription>
                            {period.label}, per {period.by}.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <TrendChart points={trends.points} />
                    </CardContent>
                </Card>
                <Card data-test="averages">
                    <CardHeader>
                        <CardTitle>Monthly averages</CardTitle>
                        <CardDescription>
                            {averages.months === 1
                                ? `${averages.from.label}.`
                                : `${averages.months} months, ${averages.from.label} through ${averages.through.label}.`}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-6">
                        <dl className="grid gap-4 sm:grid-cols-2">
                            <AverageTile
                                label="Income"
                                figure={averages.income}
                                test="average-income"
                            />
                            <AverageTile
                                label="Expenses"
                                figure={averages.spent}
                                test="average-spent"
                            />
                        </dl>
                        <div
                            className="flex flex-col gap-2"
                            data-test="average-budgets"
                        >
                            <h2 className="text-sm font-medium">
                                Spending per budget
                            </h2>
                            {averages.budgets.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    No budgets in this period.
                                </p>
                            ) : (
                                <ul className="divide-y rounded-lg border border-sidebar-border/70 dark:border-sidebar-border">
                                    {averages.budgets.map((budget) => (
                                        <li
                                            key={budget.id}
                                            className="flex items-center justify-between gap-4 px-4 py-2.5 text-sm"
                                        >
                                            <CategoryLabel
                                                name={budget.name}
                                                icon={budget.icon}
                                                color={budget.color}
                                            />
                                            <span className="text-muted-foreground">
                                                <MoneyAmount
                                                    formatted={
                                                        budget.spent.formatted
                                                    }
                                                    originalFormatted={
                                                        budget.spent
                                                            .original_formatted
                                                    }
                                                    className="font-medium text-foreground tabular-nums"
                                                />{' '}
                                                / month
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    </CardContent>
                </Card>
                <Card data-test="net-worth">
                    <CardHeader>
                        <CardTitle>Net worth</CardTitle>
                        <CardDescription>
                            Accounts and assets minus loans at the end of each{' '}
                            {period.by}, {period.label}.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-4">
                        <NetWorthChart points={net_worth.points} />
                        <p
                            className="text-sm text-muted-foreground"
                            data-test="net-worth-previous"
                        >
                            In {net_worth.previous.month} on day{' '}
                            {net_worth.previous.day}:{' '}
                            <MoneyAmount
                                formatted={net_worth.previous.balance.formatted}
                                originalFormatted={
                                    net_worth.previous.balance
                                        .original_formatted
                                }
                                className="font-medium text-foreground"
                            />
                            {net_worth.previous.percent === null ? null : (
                                <span
                                    className={cn(
                                        'font-medium',
                                        net_worth.previous.percent > 0 &&
                                            'text-success',
                                        net_worth.previous.percent < 0 &&
                                            'text-destructive',
                                    )}
                                >
                                    {' '}
                                    ({net_worth.previous.percent > 0 ? '+' : ''}
                                    {net_worth.previous.percent}%)
                                </span>
                            )}
                        </p>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

function AverageTile({
    label,
    figure,
    test,
}: {
    label: string;
    figure: OverviewFigure;
    test: string;
}) {
    return (
        <div
            className="flex flex-col gap-1 rounded-lg border border-sidebar-border/70 p-4 dark:border-sidebar-border"
            data-test={test}
        >
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="text-2xl font-semibold tracking-tight tabular-nums">
                <MoneyAmount
                    formatted={figure.formatted}
                    originalFormatted={figure.original_formatted}
                />
            </dd>
            <dd className="text-xs text-muted-foreground">Per month</dd>
        </div>
    );
}

type TrendChartRow = {
    month: string;
    label: string;
    income: number;
    spent: number;
    incomeFormatted: string;
    spentFormatted: string;
    incomeOriginalFormatted: string | null;
    spentOriginalFormatted: string | null;
};

function trendChartData(points: InsightsTrendPoint[]): TrendChartRow[] {
    return points.map((month) => ({
        month: month.short_label,
        label: month.label,
        income: chartAmount(month.income.amount),
        spent: chartAmount(month.spent.amount),
        incomeFormatted: month.income.formatted,
        spentFormatted: month.spent.formatted,
        incomeOriginalFormatted: month.income.original_formatted,
        spentOriginalFormatted: month.spent.original_formatted,
    }));
}

function TrendChart({ points }: { points: InsightsTrendPoint[] }) {
    return (
        <ChartContainer
            config={chartConfig}
            className="aspect-auto h-72 w-full"
            aria-label="Bar chart of income and spending"
        >
            <BarChart
                accessibilityLayer
                data={trendChartData(points)}
                margin={{ left: 12, right: 12 }}
            >
                <CartesianGrid vertical={false} />
                <XAxis
                    dataKey="month"
                    tickLine={false}
                    tickMargin={10}
                    axisLine={false}
                    minTickGap={16}
                />
                <YAxis
                    tickLine={false}
                    axisLine={false}
                    tickMargin={8}
                    minTickGap={16}
                    width={72}
                />
                <ChartTooltip
                    cursor={false}
                    content={<TrendTooltipContent indicator="dashed" />}
                />
                <ChartLegend content={<ChartLegendContent />} />
                <Bar dataKey="income" fill="var(--color-income)" radius={4} />
                <Bar dataKey="spent" fill="var(--color-spent)" radius={4} />
            </BarChart>
        </ChartContainer>
    );
}

function NetWorthChart({ points }: { points: InsightsNetWorthPoint[] }) {
    return (
        <ChartContainer
            config={netWorthChartConfig}
            className="aspect-auto h-72 w-full"
            aria-label="Line chart of net worth"
        >
            <LineChart
                accessibilityLayer
                data={netWorthChartData(points)}
                margin={{ left: 12, right: 12 }}
            >
                <CartesianGrid vertical={false} />
                <XAxis
                    dataKey="month"
                    tickLine={false}
                    axisLine={false}
                    tickMargin={8}
                    minTickGap={16}
                />
                <YAxis
                    dataKey="netWorth"
                    tickLine={false}
                    axisLine={false}
                    tickMargin={8}
                    minTickGap={16}
                    width={72}
                />
                <ChartTooltip
                    cursor={false}
                    content={<NetWorthTooltipContent />}
                />
                <Line
                    dataKey="netWorth"
                    type="monotone"
                    stroke="var(--color-netWorth)"
                    strokeWidth={2}
                    dot={false}
                />
            </LineChart>
        </ChartContainer>
    );
}

type NetWorthChartRow = {
    month: string;
    label: string;
    netWorth: number;
    netWorthFormatted: string;
    netWorthOriginalFormatted: string | null;
    debtFormatted: string | null;
};

function netWorthChartData(
    points: InsightsNetWorthPoint[],
): NetWorthChartRow[] {
    return points.map((month) => ({
        month: month.short_label,
        label: month.label,
        netWorth: chartAmount(month.net_worth.amount),
        netWorthFormatted: month.net_worth.formatted,
        netWorthOriginalFormatted: month.net_worth.original_formatted,
        debtFormatted:
            Number(month.debt.amount) === 0 ? null : month.debt.formatted,
    }));
}

function TrendTooltipContent({
    payload,
    ...props
}: ComponentProps<typeof ChartTooltipContent>) {
    const label = payload?.[0]?.payload?.label;

    return (
        <ChartTooltipContent
            {...props}
            payload={payload}
            label={typeof label === 'string' ? label : props.label}
            formatter={(value, name, item) => {
                const series = name === 'spent' ? 'spent' : 'income';

                return (
                    <MoneyTooltipRow
                        label={chartConfig[series].label}
                        formatted={item.payload?.[`${series}Formatted`]}
                        original={item.payload?.[`${series}OriginalFormatted`]}
                        fallback={value}
                    />
                );
            }}
        />
    );
}

function NetWorthTooltipContent({
    payload,
    ...props
}: ComponentProps<typeof ChartTooltipContent>) {
    const label = payload?.[0]?.payload?.label;

    return (
        <ChartTooltipContent
            {...props}
            payload={payload}
            label={typeof label === 'string' ? label : props.label}
            formatter={(value, _name, item) => (
                <span className="flex flex-1 flex-col gap-1">
                    <MoneyTooltipRow
                        label={netWorthChartConfig.netWorth.label}
                        formatted={item.payload?.netWorthFormatted}
                        original={item.payload?.netWorthOriginalFormatted}
                        fallback={value}
                    />
                    {typeof item.payload?.debtFormatted === 'string' ? (
                        <MoneyTooltipRow
                            label="Loans owed"
                            formatted={item.payload.debtFormatted}
                            original={null}
                            fallback={item.payload.debtFormatted}
                        />
                    ) : null}
                </span>
            )}
        />
    );
}

function MoneyTooltipRow({
    label,
    formatted,
    original,
    fallback,
}: {
    label: ReactNode;
    formatted: unknown;
    original: unknown;
    fallback: unknown;
}) {
    return (
        <span className="flex flex-1 items-center justify-between gap-2">
            <span className="text-muted-foreground">{label}</span>
            <span className="font-medium text-foreground tabular-nums">
                {typeof formatted === 'string' ? formatted : String(fallback)}
                {typeof original === 'string' ? (
                    <span className="font-normal text-muted-foreground">
                        {' '}
                        {original}
                    </span>
                ) : null}
            </span>
        </span>
    );
}

function chartAmount(amount: string): number {
    const value = Number(amount);

    return Number.isFinite(value) ? value : 0;
}

Insights.layout = {
    breadcrumbs: [
        {
            title: 'Insights',
            href: insights(),
        },
    ],
};
