import { MoneyAmount } from '@/components/money-amount';
import type { OverviewFigure } from '@/types/overview';

export function AverageFigure({
    label,
    figure,
    months,
    from,
    through,
    'data-test': dataTest,
}: {
    label: string;
    figure: OverviewFigure;
    months: number;
    from: string;
    through: string;
    'data-test'?: string;
}) {
    return (
        <div
            className="flex flex-col gap-1 rounded-lg bg-muted/50"
            data-test={dataTest}
        >
            <span className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                {label}
            </span>
            <span className="flex flex-wrap items-baseline gap-x-2">
                <MoneyAmount
                    formatted={figure.formatted}
                    originalFormatted={figure.original_formatted}
                    className="text-2xl font-semibold tracking-tight tabular-nums"
                />
            </span>
            <span className="text-xs text-muted-foreground">
                {months === 1 ? from : `${from} – ${through}`} · {months}{' '}
                {months === 1 ? 'month' : 'months'}
            </span>
        </div>
    );
}
