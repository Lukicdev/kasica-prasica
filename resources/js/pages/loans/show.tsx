import { Form, Head, Link, router } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import LoanEventController from '@/actions/App/Http/Controllers/LoanEventController';
import { DatePicker } from '@/components/date-picker';
import { EntityIcon } from '@/components/entity-icon';
import { FormSelect } from '@/components/form-select';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { edit, index, show } from '@/routes/loans';
import type {
    LoanDetail,
    LoanEventRow,
    LoanPreview,
    StrategyOption,
} from '@/types/loan';

export default function LoanShow({
    loan,
    strategies,
    today,
}: {
    loan: LoanDetail;
    strategies: StrategyOption[];
    today: string;
}) {
    return (
        <>
            <Head title={loan.name} />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <section className="flex flex-col gap-4 rounded-xl border border-sidebar-border/70 p-4 sm:flex-row sm:items-center sm:justify-between dark:border-sidebar-border">
                    <div className="flex flex-col gap-1">
                        <h1 className="flex items-center gap-2 text-lg font-semibold tracking-tight">
                            <EntityIcon name={loan.icon} />
                            {loan.name}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {loan.currency} · {loan.annual_rate}% a year ·{' '}
                            {loan.term_months} payments from{' '}
                            {loan.started_on_label}
                        </p>
                        {loan.note ? (
                            <p className="text-sm text-muted-foreground">
                                {loan.note}
                            </p>
                        ) : null}
                    </div>
                    <Button
                        asChild
                        variant="outline"
                        className="h-11 w-full sm:w-auto md:h-9"
                    >
                        <Link href={edit(loan.id)}>Edit</Link>
                    </Button>
                </section>

                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                    <Stat label="Owed today">
                        <p
                            className="text-2xl font-semibold tracking-tight tabular-nums"
                            data-test="loan-balance"
                        >
                            {loan.balance.formatted}
                        </p>
                        {loan.display_balance ? (
                            <p className="text-sm text-muted-foreground tabular-nums">
                                {loan.display_balance.formatted}
                            </p>
                        ) : null}
                        <div
                            className="mt-2 h-2 overflow-hidden rounded-full bg-muted"
                            role="progressbar"
                            aria-valuenow={loan.paid_percent}
                            aria-valuemin={0}
                            aria-valuemax={100}
                            aria-label="Share of the amount borrowed paid off"
                        >
                            <div
                                className="h-full rounded-full bg-primary"
                                style={{ width: `${loan.paid_percent}%` }}
                            />
                        </div>
                        <p className="text-sm text-muted-foreground">
                            {loan.paid_percent}% of the amount borrowed paid
                        </p>
                    </Stat>
                    <Stat label="Next payment">
                        {loan.next_payment ? (
                            <>
                                <p className="text-2xl font-semibold tracking-tight tabular-nums">
                                    {loan.next_payment.amount.formatted}
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    On {loan.next_payment.date_label}
                                </p>
                                <p className="text-sm text-muted-foreground tabular-nums">
                                    {loan.next_payment.interest.formatted}{' '}
                                    interest ·{' '}
                                    {loan.next_payment.principal.formatted}{' '}
                                    principal
                                </p>
                            </>
                        ) : (
                            <p className="text-2xl font-semibold">None</p>
                        )}
                    </Stat>
                    <Stat label="Paid off">
                        <p
                            className="text-2xl font-semibold tracking-tight"
                            data-test="loan-payoff"
                        >
                            {loan.payoff_label ?? 'Never'}
                        </p>
                        <p className="text-sm text-muted-foreground">
                            {loan.paid_off
                                ? `${loan.time_left_label} left · ${loan.payments_left} payments`
                                : 'The payment does not cover the interest.'}
                        </p>
                    </Stat>
                    <Stat label="Interest">
                        <p className="text-2xl font-semibold tracking-tight tabular-nums">
                            {loan.interest_left.formatted}
                        </p>
                        <p className="text-sm text-muted-foreground">
                            still to pay
                        </p>
                        <p className="text-sm text-muted-foreground tabular-nums">
                            {loan.interest_paid.formatted} paid so far
                        </p>
                    </Stat>
                </div>

                {loan.events.length > 0 ? (
                    <p
                        className="rounded-xl border border-sidebar-border/70 p-4 text-sm dark:border-sidebar-border"
                        data-test="loan-saved"
                    >
                        Compared with the original plan (
                        {loan.original.payment.formatted} a month until{' '}
                        {loan.original.payoff_label}):{' '}
                        <Savings comparison={loan.saved} />
                    </p>
                ) : null}

                <div className="grid gap-4 lg:grid-cols-2">
                    <EventForm
                        loan={loan}
                        strategies={strategies}
                        today={today}
                    />
                    <EventList loan={loan} />
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Schedule by year</CardTitle>
                        <CardDescription>
                            Counts the prepayments and statement balances above,
                            planned ones too.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <Table data-test="loan-years">
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Year</TableHead>
                                    <TableHead className="text-right">
                                        Paid
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Interest
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Principal
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Owed at year end
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {loan.years.map((year) => (
                                    <TableRow key={year.year}>
                                        <TableCell>
                                            {year.year}
                                            {year.payments < 12 ? (
                                                <span className="text-muted-foreground">
                                                    {' '}
                                                    ({year.payments})
                                                </span>
                                            ) : null}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {year.paid.formatted}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {year.interest.formatted}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {year.principal.formatted}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {year.balance.formatted}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>

                {loan.updated_by ? (
                    <p className="text-sm text-muted-foreground">
                        Last changed by {loan.updated_by}.
                    </p>
                ) : null}
            </div>
        </>
    );
}

function Stat({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <section className="flex flex-col gap-1 rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
            <p className="text-sm text-muted-foreground">{label}</p>
            {children}
        </section>
    );
}

function Savings({
    comparison,
}: {
    comparison: LoanPreview | LoanDetail['saved'];
}) {
    const sooner = comparison.months_sooner;
    const time =
        sooner === 0
            ? 'same end date'
            : `${comparison.time_sooner_label} ${sooner > 0 ? 'sooner' : 'later'}`;
    const interest = comparison.interest_saved.negative
        ? `${comparison.interest_saved.formatted.replace('-', '')} more interest`
        : `${comparison.interest_saved.formatted} less interest`;

    return (
        <span className="font-medium">
            {time}, {interest}.
        </span>
    );
}

function EventForm({
    loan,
    strategies,
    today,
}: {
    loan: LoanDetail;
    strategies: StrategyOption[];
    today: string;
}) {
    const [kind, setKind] = useState<'prepayment' | 'balance'>('prepayment');
    const [occurredOn, setOccurredOn] = useState(today);
    const [amount, setAmount] = useState('');
    const [strategy, setStrategy] = useState(strategies[0]?.value ?? '');
    const [newPayment, setNewPayment] = useState('');

    const previewReady =
        kind === 'prepayment' &&
        /^\d+(\.\d{1,2})?$/.test(amount) &&
        Number(amount) > 0 &&
        occurredOn !== '' &&
        (strategy !== 'new_payment' || /^\d+(\.\d{1,2})?$/.test(newPayment));

    const previewKey = previewReady
        ? [occurredOn, amount, strategy, newPayment].join('|')
        : '';
    const sentKey = useRef('');

    useEffect(() => {
        if (previewKey === sentKey.current) {
            return;
        }

        const timer = setTimeout(() => {
            sentKey.current = previewKey;
            const [on, value, chosen, payment] = previewKey.split('|');

            router.reload({
                only: ['loan'],
                data: {
                    preview:
                        previewKey === ''
                            ? undefined
                            : {
                                  on,
                                  amount: value,
                                  strategy: chosen,
                                  new_payment:
                                      chosen === 'new_payment' ? payment : '',
                              },
                },
            });
        }, 350);

        return () => clearTimeout(timer);
    }, [previewKey]);

    return (
        <Card>
            <CardHeader>
                <CardTitle>Add to the loan</CardTitle>
                <CardDescription>
                    A prepayment, past or planned, or the balance from a bank
                    statement. Record the money you paid as an expense as usual.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <Form
                    {...LoanEventController.store.form(loan.id)}
                    className="flex flex-col gap-4"
                    onSuccess={() => {
                        setAmount('');
                        setNewPayment('');
                    }}
                >
                    {({ processing, errors }) => (
                        <>
                            <input type="hidden" name="kind" value={kind} />
                            <ToggleGroup
                                type="single"
                                variant="outline"
                                value={kind}
                                onValueChange={(next) => {
                                    if (
                                        next === 'prepayment' ||
                                        next === 'balance'
                                    ) {
                                        setKind(next);
                                    }
                                }}
                                className="w-full"
                            >
                                <ToggleGroupItem
                                    value="prepayment"
                                    className="flex-1"
                                >
                                    Prepayment
                                </ToggleGroupItem>
                                <ToggleGroupItem
                                    value="balance"
                                    className="flex-1"
                                >
                                    Statement balance
                                </ToggleGroupItem>
                            </ToggleGroup>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="occurred_on">Date</Label>
                                    <DatePicker
                                        id="occurred_on"
                                        name="occurred_on"
                                        required
                                        value={occurredOn}
                                        onChange={setOccurredOn}
                                    />
                                    <InputError message={errors.occurred_on} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="amount">
                                        {kind === 'prepayment'
                                            ? `Amount paid (${loan.currency})`
                                            : `Balance owed (${loan.currency})`}
                                    </Label>
                                    <Input
                                        id="amount"
                                        name="amount"
                                        inputMode="decimal"
                                        required
                                        value={amount}
                                        onChange={(event) =>
                                            setAmount(event.target.value)
                                        }
                                        placeholder="0.00"
                                        className="h-11 md:h-9"
                                        data-test="loan-event-amount"
                                    />
                                    <InputError message={errors.amount} />
                                </div>
                            </div>

                            {kind === 'prepayment' ? (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="strategy">
                                            What it changes
                                        </Label>
                                        <FormSelect
                                            id="strategy"
                                            name="strategy"
                                            required
                                            value={strategy}
                                            onValueChange={setStrategy}
                                            invalid={Boolean(errors.strategy)}
                                            options={strategies}
                                        />
                                        <InputError message={errors.strategy} />
                                    </div>
                                    {strategy === 'new_payment' ? (
                                        <div className="grid gap-2">
                                            <Label htmlFor="new_payment">
                                                New monthly payment
                                            </Label>
                                            <Input
                                                id="new_payment"
                                                name="new_payment"
                                                inputMode="decimal"
                                                required
                                                value={newPayment}
                                                onChange={(event) =>
                                                    setNewPayment(
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder="0.00"
                                                className="h-11 md:h-9"
                                            />
                                            <InputError
                                                message={errors.new_payment}
                                            />
                                        </div>
                                    ) : null}
                                    {loan.preview && previewReady ? (
                                        <PreviewBox preview={loan.preview} />
                                    ) : null}
                                </>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    The schedule continues from this balance, so
                                    the bank&apos;s rounding does not add up
                                    over time.
                                </p>
                            )}

                            <Button
                                type="submit"
                                disabled={processing}
                                className="h-11 w-full sm:w-auto sm:self-start md:h-9"
                                data-test="save-loan-event"
                            >
                                {kind === 'prepayment'
                                    ? 'Add prepayment'
                                    : 'Add statement balance'}
                            </Button>
                        </>
                    )}
                </Form>
            </CardContent>
        </Card>
    );
}

function PreviewBox({ preview }: { preview: LoanPreview }) {
    return (
        <div
            className="flex flex-col gap-1 rounded-lg bg-muted p-3 text-sm"
            data-test="loan-preview"
        >
            <p className="font-medium">If you add this prepayment</p>
            <p>
                Paid off {preview.payoff_label ?? 'never'}:{' '}
                <Savings comparison={preview} />
            </p>
            {preview.payment && preview.payment_before ? (
                <p className="text-muted-foreground tabular-nums">
                    Monthly payment {preview.payment_before.formatted} →{' '}
                    {preview.payment.formatted}
                </p>
            ) : null}
        </div>
    );
}

function EventList({ loan }: { loan: LoanDetail }) {
    const remove = (event: LoanEventRow): void => {
        if (!confirm(`Remove this ${event.kind_label.toLowerCase()}?`)) {
            return;
        }

        router.delete(LoanEventController.destroy.url([loan.id, event.id]), {
            preserveScroll: true,
        });
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle>Prepayments and statements</CardTitle>
                <CardDescription>
                    Newest first. Planned ones are already counted in the payoff
                    date.
                </CardDescription>
            </CardHeader>
            <CardContent>
                {loan.events.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Nothing yet. The schedule follows the original terms.
                    </p>
                ) : (
                    <ul
                        className="divide-y divide-sidebar-border/70 dark:divide-sidebar-border"
                        data-test="loan-events"
                    >
                        {loan.events.map((event) => (
                            <li
                                key={event.id}
                                className="flex items-start gap-3 py-3"
                            >
                                <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                                    <p className="flex flex-wrap items-center gap-2 font-medium">
                                        {event.kind_label}
                                        <span className="tabular-nums">
                                            {event.amount.formatted}
                                        </span>
                                        {event.planned ? (
                                            <Badge variant="outline">
                                                Planned
                                            </Badge>
                                        ) : null}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        {event.occurred_on_label}
                                        {event.strategy_label
                                            ? ` · ${event.strategy_label}`
                                            : ''}
                                    </p>
                                    <p className="text-sm text-muted-foreground tabular-nums">
                                        Owed {event.balance_before.formatted} →{' '}
                                        {event.balance_after.formatted} ·{' '}
                                        {event.payment_after.formatted} a month
                                    </p>
                                    {event.note ? (
                                        <p className="text-sm text-muted-foreground">
                                            {event.note}
                                        </p>
                                    ) : null}
                                </div>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label={`Remove ${event.kind_label.toLowerCase()} of ${event.amount.formatted}`}
                                    onClick={() => remove(event)}
                                >
                                    <Trash2 />
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
            </CardContent>
        </Card>
    );
}

LoanShow.layout = (props: {
    loan: LoanDetail;
}): { breadcrumbs: { title: string; href: ReturnType<typeof show> }[] } => ({
    breadcrumbs: [
        { title: 'Loans', href: index() },
        { title: props.loan.name, href: show(props.loan.id) },
    ],
});
