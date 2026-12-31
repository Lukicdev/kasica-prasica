<?php

namespace App\Mcp\Concerns;

use App\Enums\TransactionType;
use App\Models\Account;
use App\Models\Category;
use App\Models\User;
use App\Money\Decimal;
use App\Money\MoneyConverter;
use App\Rules\EnabledCurrency;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\ValidationException;

/**
 * Validation and lookups shared by the tools that write or filter transactions.
 */
trait ReadsTransactionInput
{
    /**
     * Fields that may be left out. Null means the same as leaving one out.
     *
     * @return array<string, list<ValidationRule|string>>
     */
    protected function optionalRules(User $user): array
    {
        return [
            'booked_on' => ['nullable', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:1000'],
            'currency' => ['nullable', 'string', 'size:3', new EnabledCurrency($user)],
            'person_id' => ['nullable', 'integer'],
            'recurring' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function transactionMessages(): array
    {
        return [
            'amount.required' => 'Enter an amount.',
            'amount.regex' => 'Enter an amount with up to two decimal places.',
            'account_id.required' => 'Choose an account.',
            'account_id.integer' => 'Choose an account.',
            'category_id.required' => 'Choose a category.',
            'category_id.integer' => 'Choose a category.',
            'person_id.integer' => 'Choose a person.',
            'booked_on.date_format' => 'Enter a date as YYYY-MM-DD.',
            'currency.size' => 'Choose an enabled currency.',
            'note.max' => 'Keep the note under 1000 characters.',
        ];
    }

    /**
     * The validated fields that carry a value. An empty note is kept, because
     * it clears the note.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    protected function given(array $validated): array
    {
        return array_filter(
            $validated,
            fn (mixed $value, string $key): bool => $value !== null && ($value !== '' || $key === 'note'),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    protected function positiveAmount(mixed $value, TransactionType $type): string
    {
        $amount = Decimal::of($value);

        if ($amount->isNegative()) {
            throw ValidationException::withMessages([
                'amount' => $type === TransactionType::Income
                    ? 'Enter an income amount greater than zero.'
                    : 'Enter an amount greater than zero.',
            ]);
        }

        if ($amount->isZero()) {
            throw ValidationException::withMessages([
                'amount' => 'Enter an amount other than zero.',
            ]);
        }

        return $amount->toString(MoneyConverter::SCALE);
    }

    protected function findAccount(User $user, mixed $id): Account
    {
        $account = Account::query()->whereBelongsTo($user->workspace)->whereKey($id)->first();

        if (! $account instanceof Account) {
            throw ValidationException::withMessages(['account_id' => 'Choose an account.']);
        }

        return $account;
    }

    protected function findCategory(User $user, mixed $id): Category
    {
        $category = Category::query()->whereBelongsTo($user->workspace)->whereKey($id)->first();

        if (! $category instanceof Category) {
            throw ValidationException::withMessages(['category_id' => 'Choose a category.']);
        }

        return $category;
    }

    protected function findPerson(User $user, mixed $id): User
    {
        $person = User::query()->whereBelongsTo($user->workspace)->whereKey($id)->first();

        if (! $person instanceof User) {
            throw ValidationException::withMessages(['person_id' => 'Choose a person.']);
        }

        return $person;
    }
}
