import type { MoneyFigure } from '@/types/asset';

export type LoanSummary = {
    id: number;
    name: string;
    icon: string | null;
    currency: string;
    balance: MoneyFigure;
    display_balance: MoneyFigure | null;
    payment: MoneyFigure | null;
    payoff_label: string | null;
    note: string | null;
};

export type LoanFormValues = {
    id: number;
    name: string;
    icon: string | null;
    currency: string;
    principal: string;
    annual_rate: string;
    term_months: number;
    started_on: string;
    started_on_label: string;
    payment: string | null;
    note: string | null;
};

export type LoanComparison = {
    months_sooner: number;
    time_sooner_label: string;
    interest_saved: MoneyFigure;
};

export type LoanEventRow = {
    id: number;
    kind: 'prepayment' | 'balance';
    kind_label: string;
    occurred_on_label: string;
    planned: boolean;
    amount: MoneyFigure;
    strategy_label: string | null;
    balance_before: MoneyFigure;
    balance_after: MoneyFigure;
    payment_after: MoneyFigure;
    note: string | null;
};

export type LoanYear = {
    year: number;
    payments: number;
    paid: MoneyFigure;
    interest: MoneyFigure;
    principal: MoneyFigure;
    balance: MoneyFigure;
};

export type LoanPreview = LoanComparison & {
    payoff_label: string | null;
    payment: MoneyFigure | null;
    payment_before: MoneyFigure | null;
};

export type LoanDetail = LoanFormValues & {
    balance: MoneyFigure;
    display_balance: MoneyFigure | null;
    paid_percent: number;
    next_payment: {
        date_label: string;
        amount: MoneyFigure;
        interest: MoneyFigure;
        principal: MoneyFigure;
    } | null;
    payoff_label: string | null;
    paid_off: boolean;
    payments_left: number;
    time_left_label: string;
    interest_paid: MoneyFigure;
    interest_left: MoneyFigure;
    original: {
        payment: MoneyFigure;
        payoff_label: string | null;
        interest_total: MoneyFigure;
    };
    saved: LoanComparison;
    events: LoanEventRow[];
    years: LoanYear[];
    preview: LoanPreview | null;
    updated_by: string | null;
};

export type StrategyOption = {
    value: string;
    label: string;
};
