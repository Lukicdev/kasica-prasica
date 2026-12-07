<?php

namespace App\Http\Requests\Loans;

use App\Enums\LoanEventKind;
use App\Enums\PrepaymentStrategy;
use App\Models\Loan;
use App\Money\Decimal;
use App\Money\MoneyConverter;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StoreLoanEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        $loan = $this->route('loan');

        return $loan instanceof Loan
            && ($this->user()?->can('update', $loan) ?? false);
    }

    protected function prepareForValidation(): void
    {
        foreach (['strategy', 'new_payment'] as $field) {
            $value = $this->input($field);

            if (is_string($value) && trim($value) === '') {
                $this->merge([$field => null]);
            }
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Loan $loan */
        $loan = $this->route('loan');

        return [
            'kind' => ['required', Rule::enum(LoanEventKind::class)],
            'occurred_on' => ['required', 'date', 'after_or_equal:'.$loan->started_on->toDateString()],
            'amount' => ['required', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
            'strategy' => ['nullable', 'required_if:kind,prepayment', Rule::enum(PrepaymentStrategy::class)],
            'new_payment' => ['nullable', 'required_if:strategy,new_payment', 'regex:/^\d{1,13}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'kind.required' => 'Choose what happened.',
            'kind.enum' => 'Choose what happened.',
            'occurred_on.required' => 'Enter the date.',
            'occurred_on.date' => 'Enter the date.',
            'occurred_on.after_or_equal' => 'Enter a date on or after the loan started.',
            'amount.required' => 'Enter an amount.',
            'amount.regex' => 'Enter an amount of zero or more, with up to two decimal places.',
            'strategy.required_if' => 'Choose what the prepayment changes.',
            'strategy.enum' => 'Choose what the prepayment changes.',
            'new_payment.required_if' => 'Enter the new monthly payment.',
            'new_payment.regex' => 'Enter an amount above zero, with up to two decimal places.',
            'new_payment.not_regex' => 'Enter an amount above zero, with up to two decimal places.',
            'note.max' => 'Keep the note under 1000 characters.',
        ];
    }

    /**
     * @return array{
     *     kind: LoanEventKind,
     *     occurred_on: string,
     *     amount: string,
     *     strategy: PrepaymentStrategy|null,
     *     new_payment: string|null,
     *     note: string|null
     * }
     */
    public function eventAttributes(): array
    {
        $kind = LoanEventKind::from($this->string('kind')->toString());
        $occurredOn = $this->date('occurred_on')?->toDateString();
        $note = trim($this->string('note')->toString());
        $strategy = $kind === LoanEventKind::Prepayment
            ? PrepaymentStrategy::from($this->string('strategy')->toString())
            : null;

        if ($occurredOn === null) {
            throw ValidationException::withMessages(['occurred_on' => 'Enter the date.']);
        }

        return [
            'kind' => $kind,
            'occurred_on' => $occurredOn,
            'amount' => Decimal::of($this->string('amount')->toString())->toString(MoneyConverter::SCALE),
            'strategy' => $strategy,
            'new_payment' => $strategy === PrepaymentStrategy::NewPayment
                ? Decimal::of($this->string('new_payment')->toString())->toString(MoneyConverter::SCALE)
                : null,
            'note' => $note === '' ? null : $note,
        ];
    }
}
