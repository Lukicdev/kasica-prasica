import { Form, usePage } from '@inertiajs/react';
import { useState } from 'react';
import LoanController from '@/actions/App/Http/Controllers/LoanController';
import { DatePicker } from '@/components/date-picker';
import { FormSelect } from '@/components/form-select';
import { IconPicker } from '@/components/icon-picker';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { LoanFormValues } from '@/types/loan';

export function LoanForm({
    loan,
    today,
}: {
    loan?: LoanFormValues;
    today?: string;
}) {
    const { currencies } = usePage().props;
    const editing = loan !== undefined;
    const [currency, setCurrency] = useState(loan?.currency ?? currencies.base);
    const [icon, setIcon] = useState<string | null>(loan?.icon ?? 'landmark');
    const [startedOn, setStartedOn] = useState(loan?.started_on ?? today ?? '');

    return (
        <Form
            {...(editing
                ? LoanController.update.form(loan.id)
                : LoanController.store.form())}
            className="flex flex-col gap-6"
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid gap-2">
                        <Label htmlFor="name">Name</Label>
                        <Input
                            id="name"
                            name="name"
                            required
                            defaultValue={loan?.name ?? ''}
                            placeholder="Mortgage"
                            className="h-11 md:h-9"
                            data-test="loan-name"
                        />
                        <InputError message={errors.name} />
                    </div>

                    <IconPicker id="icon" value={icon} onChange={setIcon} />
                    <InputError message={errors.icon} />

                    <div className="grid gap-2">
                        <Label htmlFor="currency">Currency</Label>
                        <FormSelect
                            id="currency"
                            name="currency"
                            required
                            value={currency}
                            onValueChange={setCurrency}
                            invalid={Boolean(errors.currency)}
                            options={currencies.supported.map((option) => ({
                                value: option.code,
                                label: `${option.code} · ${option.name}`,
                            }))}
                        />
                        <InputError message={errors.currency} />
                    </div>

                    <div className="grid gap-6 sm:grid-cols-3">
                        <div className="grid gap-2">
                            <Label htmlFor="principal">Amount borrowed</Label>
                            <Input
                                id="principal"
                                name="principal"
                                inputMode="decimal"
                                required
                                defaultValue={loan?.principal ?? ''}
                                placeholder="125000.00"
                                className="h-11 md:h-9"
                            />
                            <InputError message={errors.principal} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="annual_rate">
                                Yearly interest rate (%)
                            </Label>
                            <Input
                                id="annual_rate"
                                name="annual_rate"
                                inputMode="decimal"
                                required
                                defaultValue={loan?.annual_rate ?? ''}
                                placeholder="4.65"
                                className="h-11 md:h-9"
                            />
                            <InputError message={errors.annual_rate} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="term_months">
                                Number of payments
                            </Label>
                            <Input
                                id="term_months"
                                name="term_months"
                                inputMode="numeric"
                                required
                                defaultValue={loan?.term_months ?? ''}
                                placeholder="360"
                                className="h-11 md:h-9"
                            />
                            <InputError message={errors.term_months} />
                        </div>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="started_on">Started on</Label>
                        <DatePicker
                            id="started_on"
                            name="started_on"
                            required
                            value={startedOn}
                            onChange={setStartedOn}
                        />
                        <p className="text-sm text-muted-foreground">
                            The day the full amount was owed. Payments fall on
                            the same day of each following month.
                        </p>
                        <InputError message={errors.started_on} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="payment">Monthly payment</Label>
                        <Input
                            id="payment"
                            name="payment"
                            inputMode="decimal"
                            defaultValue={loan?.payment ?? ''}
                            placeholder="Calculated"
                            className="h-11 md:h-9"
                        />
                        <p className="text-sm text-muted-foreground">
                            Leave empty to calculate it. Enter the bank&apos;s
                            figure if it differs by a few cents.
                        </p>
                        <InputError message={errors.payment} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="note">Note</Label>
                        <Textarea
                            id="note"
                            name="note"
                            defaultValue={loan?.note ?? ''}
                            rows={3}
                            placeholder="Optional"
                            aria-invalid={errors.note ? true : undefined}
                        />
                        <InputError message={errors.note} />
                    </div>

                    <Button
                        type="submit"
                        disabled={processing}
                        className="h-11 w-full sm:w-auto md:h-9"
                        data-test="save-loan"
                    >
                        {editing ? 'Save changes' : 'Create loan'}
                    </Button>
                </>
            )}
        </Form>
    );
}
