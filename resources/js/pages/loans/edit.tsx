import { Head, router } from '@inertiajs/react';
import LoanController from '@/actions/App/Http/Controllers/LoanController';
import { LoanForm } from '@/components/loan-form';
import { Button } from '@/components/ui/button';
import { edit, index, show } from '@/routes/loans';
import type { LoanFormValues } from '@/types/loan';

export default function EditLoan({ loan }: { loan: LoanFormValues }) {
    const remove = (): void => {
        if (
            !confirm(
                'Delete this loan and its prepayments? This cannot be undone.',
            )
        ) {
            return;
        }

        router.delete(LoanController.destroy.url(loan.id));
    };

    return (
        <>
            <Head title={`Edit ${loan.name}`} />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <section className="flex flex-col gap-4 rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                    <div className="flex flex-col gap-1">
                        <h1 className="text-lg font-semibold tracking-tight">
                            Edit {loan.name}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Change the terms. Prepayments and statement balances
                            are kept.
                        </p>
                    </div>
                </section>

                <LoanForm loan={loan} />

                <section className="flex flex-col gap-3 border-t pt-6">
                    <h2 className="font-medium">Delete</h2>
                    <p className="text-sm text-muted-foreground">
                        Net worth stops subtracting this loan. Your recorded
                        payments stay.
                    </p>
                    <Button
                        type="button"
                        variant="destructive"
                        className="h-11 w-full sm:w-auto md:h-9"
                        onClick={remove}
                        data-test="delete-loan"
                    >
                        Delete loan
                    </Button>
                </section>
            </div>
        </>
    );
}

EditLoan.layout = (props: {
    loan: LoanFormValues;
}): { breadcrumbs: { title: string; href: ReturnType<typeof index> }[] } => ({
    breadcrumbs: [
        { title: 'Loans', href: index() },
        { title: props.loan.name, href: show(props.loan.id) },
        { title: 'Edit', href: edit(props.loan.id) },
    ],
});
