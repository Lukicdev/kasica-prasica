import { Head } from '@inertiajs/react';
import { LoanForm } from '@/components/loan-form';
import { create, index } from '@/routes/loans';

export default function CreateLoan({ today }: { today: string }) {
    return (
        <>
            <Head title="New loan" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <section className="flex flex-col gap-4 rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                    <div className="flex flex-col gap-1">
                        <h1 className="text-lg font-semibold tracking-tight">
                            New loan
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Enter the terms from the loan contract. Keep
                            recording the monthly payments as expenses; the loan
                            only tracks what is still owed.
                        </p>
                    </div>
                </section>
                <LoanForm today={today} />
            </div>
        </>
    );
}

CreateLoan.layout = {
    breadcrumbs: [
        { title: 'Loans', href: index() },
        { title: 'New loan', href: create() },
    ],
};
