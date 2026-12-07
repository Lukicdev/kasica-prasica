<?php

namespace App\Concerns;

use App\Enums\Icon;
use App\Money\Decimal;
use App\Money\MoneyConverter;
use App\Rules\EnabledCurrency;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

/**
 * @phpstan-require-extends FormRequest
 */
trait LoanValidationRules
{
    protected function prepareForValidation(): void
    {
        $icon = $this->input('icon');
        $payment = $this->input('payment');

        $this->merge([
            'icon' => is_string($icon) && trim($icon) === '' ? null : $icon,
            'payment' => is_string($payment) && trim($payment) === '' ? null : $payment,
        ]);
    }

    /**
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    protected function loanRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'icon' => ['nullable', Rule::enum(Icon::class)],
            'currency' => ['required', 'string', 'size:3', new EnabledCurrency($this->user())],
            'principal' => ['required', 'regex:/^\d{1,13}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'annual_rate' => ['required', 'regex:/^\d{1,2}(\.\d{1,4})?$/'],
            'term_months' => ['required', 'integer', 'min:1', 'max:600'],
            'started_on' => ['required', 'date'],
            'payment' => ['nullable', 'regex:/^\d{1,13}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function loanMessages(): array
    {
        return [
            'name.required' => 'Enter a name.',
            'name.max' => 'Keep the name under 100 characters.',
            'icon.enum' => 'Choose an icon from the list.',
            'currency.required' => 'Choose a currency.',
            'currency.size' => 'Choose a currency.',
            'principal.required' => 'Enter the amount borrowed.',
            'principal.regex' => 'Enter an amount above zero, with up to two decimal places.',
            'principal.not_regex' => 'Enter an amount above zero, with up to two decimal places.',
            'annual_rate.required' => 'Enter the yearly interest rate.',
            'annual_rate.regex' => 'Enter a rate such as 4.65, with up to four decimal places.',
            'term_months.required' => 'Enter how many monthly payments the loan has.',
            'term_months.integer' => 'Enter a whole number of months.',
            'term_months.min' => 'Enter at least one month.',
            'term_months.max' => 'Enter 600 months or fewer.',
            'started_on.required' => 'Enter the date the loan started.',
            'started_on.date' => 'Enter the date the loan started.',
            'payment.regex' => 'Enter an amount above zero, with up to two decimal places.',
            'payment.not_regex' => 'Enter an amount above zero, with up to two decimal places.',
            'note.max' => 'Keep the note under 1000 characters.',
        ];
    }

    /**
     * A payment that does not cover the first month's interest never pays
     * the loan off.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || $this->input('payment') === null) {
                return;
            }

            $interest = Decimal::of($this->string('principal')->toString())
                ->multiply(Decimal::of($this->string('annual_rate')->toString()))
                ->divide(Decimal::of('1200'), 2);
            $payment = Decimal::of($this->string('payment')->toString());

            if (! $payment->subtract($interest)->isNegative() && ! $payment->subtract($interest)->isZero()) {
                return;
            }

            $validator->errors()->add('payment', 'The payment must be more than the first month\'s interest.');
        });
    }

    /**
     * @return array{
     *     name: string,
     *     icon: string|null,
     *     currency: string,
     *     principal: string,
     *     annual_rate: string,
     *     term_months: int,
     *     started_on: string,
     *     payment: string|null,
     *     note: string|null
     * }
     */
    public function loanAttributes(): array
    {
        $note = trim($this->string('note')->toString());
        $icon = trim($this->string('icon')->toString());
        $payment = trim($this->string('payment')->toString());
        $startedOn = $this->date('started_on')?->toDateString();

        if ($startedOn === null) {
            throw ValidationException::withMessages([
                'started_on' => 'Enter the date the loan started.',
            ]);
        }

        return [
            'name' => trim($this->string('name')->toString()),
            'icon' => $icon === '' ? null : $icon,
            'currency' => strtoupper($this->string('currency')->toString()),
            'principal' => Decimal::of($this->string('principal')->toString())->toString(MoneyConverter::SCALE),
            'annual_rate' => Decimal::of($this->string('annual_rate')->toString())->toString(4),
            'term_months' => $this->integer('term_months'),
            'started_on' => $startedOn,
            'payment' => $payment === '' ? null : Decimal::of($payment)->toString(MoneyConverter::SCALE),
            'note' => $note === '' ? null : $note,
        ];
    }
}
