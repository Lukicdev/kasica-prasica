<?php

namespace App\Http\Requests\Loans;

use App\Concerns\LoanValidationRules;
use App\Models\Loan;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreLoanRequest extends FormRequest
{
    use LoanValidationRules;

    public function authorize(): bool
    {
        return $this->user()?->can('create', Loan::class) ?? false;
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
