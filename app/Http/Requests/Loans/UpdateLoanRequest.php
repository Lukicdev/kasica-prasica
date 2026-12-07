<?php

namespace App\Http\Requests\Loans;

use App\Concerns\LoanValidationRules;
use App\Models\Loan;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateLoanRequest extends FormRequest
{
    use LoanValidationRules;

    public function authorize(): bool
    {
        $loan = $this->route('loan');

        return $loan instanceof Loan
            && ($this->user()?->can('update', $loan) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return $this->loanRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->loanMessages();
    }
}
