import type { OverviewExpenseRow, OverviewFigure } from '@/types/overview';

export type InsightsMonth = {
    value: string;
    label: string;
};

export type InsightsTrendPoint = {
    value: string;
    label: string;
    short_label: string;
    income: OverviewFigure;
    spent: OverviewFigure;
};

export type InsightsTrends = {
    points: InsightsTrendPoint[];
    summary: {
        net: OverviewFigure;
        income: OverviewFigure;
        spent: OverviewFigure;
        change: OverviewFigure;
    };
};

export type InsightsIncomeRow = {
    id: number | null;
    name: string;
    icon: string | null;
    color: string | null;
    archived: boolean;
    earned: OverviewFigure;
    share: number;
};

export type InsightsIncomePersonRow = {
    id: number | null;
    name: string;
    earned: OverviewFigure;
    share: number;
    categories: InsightsIncomeRow[];
};

export type InsightsAverages = {
    from: InsightsMonth;
    through: InsightsMonth;
    months: number;
    categories: OverviewExpenseRow[];
    spent: OverviewFigure;
    income: OverviewFigure;
    income_categories: InsightsIncomeRow[];
    income_people: InsightsIncomePersonRow[];
};

export type InsightsMoneyMapRow = {
    key: string;
    kind: 'income' | 'refund' | 'shortfall' | 'expense' | 'left_over';
    name: string;
    color: string | null;
    amount: OverviewFigure;
    share: number;
};

export type InsightsMoneyMap = {
    total: OverviewFigure;
    sources: InsightsMoneyMapRow[];
    uses: InsightsMoneyMapRow[];
};

export type InsightsNetWorthPoint = {
    value: string;
    label: string;
    short_label: string;
    net_worth: OverviewFigure;
    debt: OverviewFigure;
};

export type InsightsNetWorth = {
    points: InsightsNetWorthPoint[];
    summary: {
        net_worth: OverviewFigure;
        change: OverviewFigure;
        percent: number | null;
        assets: OverviewFigure;
        liabilities: OverviewFigure;
    };
    previous: {
        month: string;
        day: number;
        balance: OverviewFigure;
        percent: number | null;
    };
};

export type InsightsRange =
    | 'this_month'
    | 'last_month'
    | '6m'
    | 'ytd'
    | '1y'
    | '2y'
    | 'custom';

export type InsightsGranularity = 'day' | 'week' | 'month' | 'year';

export type InsightsPeriodQuery = Record<string, string>;

export type InsightsPeriod = {
    range: InsightsRange;
    by: InsightsGranularity;
    from: string;
    to: string;
    label: string;
    query: InsightsPeriodQuery;
    previous: InsightsPeriodQuery;
    next: InsightsPeriodQuery | null;
};
