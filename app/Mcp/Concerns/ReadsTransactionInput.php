<?php

namespace App\Mcp\Concerns;

use App\Enums\TransactionType;
use App\Models\Account;
use App\Models\Category;
use App\Models\User;
use App\Money\Decimal;
use App\Money\MoneyConverter;
use Illuminate\Validation\ValidationException;

/**
 * Validation and lookups shared by the tools that record transactions.
 */
trait ReadsTransactionInput
{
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
        ];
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
}
