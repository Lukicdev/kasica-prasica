import type { OverviewFigure } from '@/types/overview';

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
};

export type InsightsAverages = {
    from: InsightsMonth;
    through: InsightsMonth;
    months: number;
    income: OverviewFigure;
    spent: OverviewFigure;
    budgets: InsightsBudgetAverage[];
};

export type InsightsBudgetAverage = {
    id: number;
    name: string;
    icon: string | null;
    color: string | null;
    spent: OverviewFigure;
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
