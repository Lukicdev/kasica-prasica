import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { EntityIcon } from '@/components/entity-icon';
import { Button } from '@/components/ui/button';
import { create, index, show } from '@/routes/loans';
import type { MoneyFigure } from '@/types/asset';
import type { LoanSummary } from '@/types/loan';

export default function Loans({
    loans,
    total,
}: {
    loans: LoanSummary[];
    total: MoneyFigure;
}) {
    return (
        <>
            <Head title="Loans" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <section className="flex flex-col gap-4 rounded-xl border border-sidebar-border/70 p-4 sm:flex-row sm:items-center sm:justify-between dark:border-sidebar-border">
                    <div className="flex flex-col gap-1">
                        <h1 className="text-lg font-semibold tracking-tight">
                            Loans
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            What is still owed, worked out from each loan&apos;s
                            terms and prepayments. Net worth subtracts it.
                        </p>
                    </div>
                    <Button asChild className="h-11 w-full sm:w-auto md:h-9">
                        <Link href={create()} data-test="new-loan">
                            <Plus data-icon="inline-start" />
                            New loan
                        </Link>
                    </Button>
                </section>
                <section className="overflow-hidden rounded-xl border border-sidebar-border/70 bg-card dark:border-sidebar-border">
                    {loans.length === 0 ? (
                        <div className="flex flex-col gap-1 px-4 py-6">
                            <h2 className="font-medium">No loans yet</h2>
                            <p className="text-sm text-muted-foreground">
                                Add a mortgage or any other loan to see what is
                                left to pay and when it ends.
                            </p>
                        </div>
                    ) : (
                        <ul className="divide-y divide-sidebar-border/70 dark:divide-sidebar-border">
                            {loans.map((loan) => (
                                <LoanRow key={loan.id} loan={loan} />
                            ))}
                        </ul>
                    )}

                    <div className="flex items-baseline justify-between gap-3 border-t border-sidebar-border/70 px-4 py-3 dark:border-sidebar-border">
                        <span className="text-sm text-muted-foreground">
                            Owed in {total.currency}
                        </span>
                        <span
                            className="font-medium tabular-nums"
                            data-test="loan-total"
                        >
                            {total.formatted}
                        </span>
                    </div>
                </section>
            </div>
        </>
    );
}

function LoanRow({ loan }: { loan: LoanSummary }) {
    const details = [
        loan.payment ? `${loan.payment.formatted} a month` : null,
        loan.payoff_label ? `ends ${loan.payoff_label}` : null,
    ]
        .filter(Boolean)
        .join(' · ');

    return (
        <li>
            <Link
                href={show(loan.id)}
                className="flex items-center gap-3 px-4 py-3 transition-colors hover:bg-accent focus-visible:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset"
            >
                <EntityIcon name={loan.icon} />
                <span className="flex min-w-0 flex-1 flex-col">
                    <span className="truncate font-medium">{loan.name}</span>
                    <span className="truncate text-sm text-muted-foreground">
                        {details || 'Paid off'}
                    </span>
                </span>
                <span className="flex shrink-0 flex-col items-end">
                    <span className="font-medium tabular-nums">
                        {loan.balance.formatted}
                    </span>
                    {loan.display_balance ? (
                        <span className="text-sm text-muted-foreground tabular-nums">
                            {loan.display_balance.formatted}
                        </span>
                    ) : null}
                </span>
            </Link>
        </li>
    );
}

Loans.layout = {
    breadcrumbs: [{ title: 'Loans', href: index() }],
};
