import { Head } from '@inertiajs/react';
import {
    type ComponentProps,
    type CSSProperties,
    type ReactNode,
    useState,
} from 'react';
import {
    Bar,
    BarChart,
    CartesianGrid,
    Line,
    LineChart,
    XAxis,
    YAxis,
} from 'recharts';
import { AverageFigure } from '@/components/average-figure';
import { CategorySpendingBars } from '@/components/category-spending-bars';
import { IncomeBars } from '@/components/income-bars';
import { InsightsPeriodBar } from '@/components/insights-period-bar';
import { MoneyAmount } from '@/components/money-amount';
import { MoneyMap } from '@/components/money-map';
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
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { cn } from '@/lib/utils';
import { index as insights } from '@/routes/insights';
import type {
    InsightsAverages,
    InsightsMoneyMap,
    InsightsNetWorth,
    InsightsNetWorthPoint,
    InsightsPeriod,
    InsightsTrendPoint,
    InsightsTrends,
} from '@/types/insights';
import type { OverviewFigure } from '@/types/overview';

type InsightsTab = 'net-worth' | 'income-expenses' | 'money-map';

const tabs: { value: InsightsTab; label: string }[] = [
    { value: 'net-worth', label: 'Net Worth' },
    { value: 'income-expenses', label: 'Income vs Expenses' },
    { value: 'money-map', label: 'Money Map' },
];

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
    money_map,
    net_worth,
}: {
    period: InsightsPeriod;
    trends: InsightsTrends;
    averages: InsightsAverages;
    money_map: InsightsMoneyMap;
    net_worth: InsightsNetWorth;
}) {
    const [tab, setTab] = useState<InsightsTab>('net-worth');

    return (
        <>
            <Head title="Insights" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <header className="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                    <div className="flex flex-col gap-1">
                        <p className="text-xs text-muted-foreground">
                            Insights
                        </p>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            {tabs.find((item) => item.value === tab)?.label}
                        </h1>
                    </div>
                    <InsightsPeriodBar period={period} />
                </header>
                <Tabs
                    value={tab}
                    onValueChange={(next) => setTab(next as InsightsTab)}
                >
                    <TabsList aria-label="Insights">
                        {tabs.map((item) => (
                            <TabsTrigger
                                key={item.value}
                                value={item.value}
                                data-test={`tab-${item.value}`}
                            >
                                {item.label}
                            </TabsTrigger>
                        ))}
                    </TabsList>
                    <TabsContent value="net-worth">
                        <NetWorthSummary summary={net_worth.summary} />
                        <Card data-test="net-worth">
                            <CardHeader>
                                <CardTitle>Net worth</CardTitle>
                                <CardDescription>
                                    Accounts and assets minus loans at the end
                                    of each {period.by}, {period.label}.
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
                                        formatted={
                                            net_worth.previous.balance.formatted
                                        }
                                        originalFormatted={
                                            net_worth.previous.balance
                                                .original_formatted
                                        }
                                        className="font-medium text-foreground"
                                    />
                                    {net_worth.previous.percent ===
                                    null ? null : (
                                        <span
                                            className={cn(
                                                'font-medium',
                                                net_worth.previous.percent >
                                                    0 && 'text-success',
                                                net_worth.previous.percent <
                                                    0 && 'text-destructive',
                                            )}
                                        >
                                            {' '}
                                            (
                                            {net_worth.previous.percent > 0
                                                ? '+'
                                                : ''}
                                            {net_worth.previous.percent}%)
                                        </span>
                                    )}
                                </p>
                            </CardContent>
                        </Card>
                    </TabsContent>
                    <TabsContent value="income-expenses">
                        <IncomeExpensesSummary summary={trends.summary} />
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
                        <CategorySpendingBars
                            rows={averages.categories}
                            title="Spending per category"
                            description="Average spending per month against the average monthly budget."
                            label="Average monthly spending by category"
                            summary={
                                <AverageFigure
                                    label="Average spending"
                                    figure={averages.spent}
                                    months={averages.months}
                                    from={averages.from.label}
                                    through={averages.through.label}
                                    data-test="spending-average"
                                />
                            }
                            empty="No spending or budgets in this period."
                            className="gap-6 p-6"
                            data-test="average-categories"
                        />
                        <IncomeBars
                            average={averages.income}
                            months={averages.months}
                            from={averages.from.label}
                            through={averages.through.label}
                            categories={averages.income_categories}
                            people={averages.income_people}
                            className="gap-6 p-6"
                            data-test="average-income"
                        />
                    </TabsContent>
                    <TabsContent value="money-map">
                        <IncomeExpensesSummary summary={trends.summary} />
                        <Card data-test="money-map">
                            <CardHeader>
                                <CardTitle>Money map</CardTitle>
                                <CardDescription>
                                    Where money came from and where it went,{' '}
                                    {period.label}.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <MoneyMap map={money_map} />
                            </CardContent>
                        </Card>
                    </TabsContent>
                </Tabs>
            </div>
        </>
    );
}

function NetWorthSummary({
    summary,
}: {
    summary: InsightsNetWorth['summary'];
}) {
    return (
        <SummaryCard
            title="Net worth"
            total={summary.net_worth}
            change={summary.change}
            percent={summary.percent}
            comparedTo="start of period"
            figures={[
                {
                    label: 'Accounts & assets',
                    color: 'var(--chart-1)',
                    figure: summary.assets,
                    test: 'net-worth-assets',
                },
                {
                    label: 'Liabilities',
                    color: 'var(--destructive)',
                    figure: summary.liabilities,
                    test: 'net-worth-liabilities',
                },
            ]}
            data-test="net-worth-summary"
        />
    );
}

function IncomeExpensesSummary({
    summary,
}: {
    summary: InsightsTrends['summary'];
}) {
    return (
        <SummaryCard
            title="Income vs expenses"
            total={summary.net}
            change={summary.change}
            percent={null}
            comparedTo="previous period"
            figures={[
                {
                    label: 'Income',
                    color: 'var(--color-income)',
                    figure: summary.income,
                    test: 'summary-income',
                },
                {
                    label: 'Expenses',
                    color: 'var(--color-spent)',
                    figure: summary.spent,
                    test: 'summary-spent',
                },
            ]}
            style={
                {
                    '--color-income': chartConfig.income.color,
                    '--color-spent': chartConfig.spent.color,
                } as CSSProperties
            }
            data-test="income-expenses-summary"
        />
    );
}

function SummaryCard({
    title,
    total,
    change,
    percent,
    comparedTo,
    figures,
    style,
    'data-test': test,
}: {
    title: string;
    total: OverviewFigure;
    change: OverviewFigure;
    percent: number | null;
    comparedTo: string;
    figures: {
        label: string;
        color: string;
        figure: OverviewFigure;
        test: string;
    }[];
    style?: CSSProperties;
    'data-test': string;
}) {
    const rising = Number(change.base_amount) > 0;
    const changeTone = change.negative
        ? 'text-destructive'
        : rising
          ? 'text-success'
          : 'text-muted-foreground';

    return (
        <Card data-test={test} className="py-5" style={style}>
            <CardContent className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div className="flex flex-col gap-1">
                    <span className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                        {title}
                    </span>
                    <div
                        className="flex flex-wrap items-baseline gap-3"
                        data-test="summary-total"
                    >
                        <MoneyAmount
                            formatted={total.formatted}
                            originalFormatted={total.original_formatted}
                            className="text-3xl font-semibold tracking-tight tabular-nums"
                        />
                        {percent === null ? null : (
                            <span
                                className={cn(
                                    'text-sm font-medium tabular-nums',
                                    changeTone,
                                )}
                                data-test="summary-percent"
                            >
                                {percent > 0 ? '+' : ''}
                                {percent.toFixed(1)}%
                            </span>
                        )}
                    </div>
                    <span
                        className="text-xs text-muted-foreground tabular-nums"
                        data-test="summary-change"
                    >
                        {rising ? '+' : ''}
                        {change.formatted} vs {comparedTo}
                    </span>
                </div>
                <dl className="flex gap-8">
                    {figures.map((item) => (
                        <SummaryFigure key={item.test} {...item} />
                    ))}
                </dl>
            </CardContent>
        </Card>
    );
}

function SummaryFigure({
    label,
    color,
    figure,
    test,
}: {
    label: string;
    color: string;
    figure: OverviewFigure;
    test: string;
}) {
    return (
        <div className="flex flex-col gap-1" data-test={test}>
            <dt className="flex items-center gap-2 text-xs text-muted-foreground">
                <span
                    className="size-2.5 rounded-full"
                    style={{ backgroundColor: color }}
                    aria-hidden
                />
                {label}
            </dt>
            <dd className="text-lg font-semibold tabular-nums">
                <MoneyAmount
                    formatted={figure.formatted}
                    originalFormatted={figure.original_formatted}
                />
            </dd>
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
