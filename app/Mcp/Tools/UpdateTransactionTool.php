<?php

namespace App\Mcp\Tools;

use App\Actions\Transactions\UpdateTransaction;
use App\Catalogs\TransactionCatalog;
use App\Mcp\Concerns\ReadsTransactionInput;
use App\Models\Transaction;
use App\Models\User;
use App\Money\Decimal;
use App\Money\MoneyConverter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('update_transaction')]
#[Title('Update transaction')]
#[Description('Changes an income or expense in the authenticated member\'s workspace. Takes the transaction id from list_transactions and only the fields to change. Fields left out keep their value. Income cannot become an expense or the other way around, and transfers and balance adjustments can only be changed in the app. If several transactions match what the user describes, ask which one before changing anything.')]
#[IsOpenWorld(false)]
#[IsDestructive]
#[IsIdempotent]
class UpdateTransactionTool extends Tool
{
    use ReadsTransactionInput;

    /**
     * Handle the tool request.
     */
    public function handle(
        Request $request,
        UpdateTransaction $update,
        TransactionCatalog $catalog,
    ): Response|ResponseFactory {
        $user = $request->user();

        if (! $user instanceof User) {
            return Response::error('Authentication required.');
        }

        $given = $this->given($request->validate([
            'transaction_id' => ['required', 'integer'],
            'amount' => ['nullable', 'regex:/^-?\d{1,13}(\.\d{1,2})?$/'],
            'account_id' => ['nullable', 'integer'],
            'category_id' => ['nullable', 'integer'],
            ...$this->optionalRules($user),
        ], $this->transactionMessages()));

        $transaction = Transaction::query()
            ->whereBelongsTo($user->workspace)
            ->whereKey($given['transaction_id'])
            ->first();

        if (! $transaction instanceof Transaction) {
            return Response::error('Choose a transaction from list_transactions.');
        }

        Gate::authorize('update', $transaction);

        if (! $transaction->type->isIncomeOrExpense()) {
            return Response::error('Transfers and balance adjustments can only be changed in the app.');
        }

        if (count($given) === 1) {
            return Response::error('Give at least one field to change.');
        }

        $attributes = [
            'type' => $transaction->type,
            'amount' => isset($given['amount'])
                ? $this->signedAmount($transaction, $given['amount'])
                : (string) $transaction->amount,
            'currency' => strtoupper((string) ($given['currency'] ?? $transaction->currency)),
            'booked_on' => (string) ($given['booked_on'] ?? $transaction->booked_on->toDateString()),
            'note' => isset($given['note']) ? (string) $given['note'] : $transaction->note,
        ];

        if (isset($given['category_id'])) {
            $attributes['category'] = $this->findCategory($user, $given['category_id']);
        }

        if (isset($given['person_id'])) {
            $attributes['person'] = $this->findPerson($user, $given['person_id']);
        }

        if (isset($given['recurring'])) {
            $attributes['recurring'] = (bool) $given['recurring'];
        }

        $account = isset($given['account_id'])
            ? $this->findAccount($user, $given['account_id'])
            : $transaction->account;

        $update->handle($transaction, $account, $user, $attributes);

        // Reload the relations, which still point at the previous records.
        return Response::structured($catalog->detail($transaction->refresh(), $user));
    }

    /**
     * A refund is stored as a negative expense and stays a refund.
     */
    private function signedAmount(Transaction $transaction, mixed $value): string
    {
        $amount = $this->positiveAmount($value, $transaction->type);

        return $transaction->isRefund()
            ? Decimal::of('0')->subtract(Decimal::of($amount))->toString(MoneyConverter::SCALE)
            : $amount;
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'transaction_id' => $schema->integer()
                ->description('Id of the income or expense, from list_transactions.')
                ->required(),
            'amount' => $schema->string()
                ->description('New amount in the transaction currency, greater than zero, with up to two decimal places and no thousands separator. A refund stays a refund, so give its amount without a minus sign.')
                ->pattern('^\d{1,13}(\.\d{1,2})?$'),
            'account_id' => $schema->integer()
                ->description('Id of an active account to move it to, from list_accounts_and_categories. The transaction keeps its currency unless currency is given too.'),
            'category_id' => $schema->integer()
                ->description('Id of an active category of the same kind, from list_accounts_and_categories.'),
            'booked_on' => $schema->string()
                ->description('New date as YYYY-MM-DD.')
                ->format('date'),
            'note' => $schema->string()
                ->description('New note, replacing the old one. An empty string clears it.')
                ->max(1000),
            'currency' => $schema->string()
                ->description('Code of an enabled currency, such as EUR. This relabels the amount and does not convert it.'),
            'person_id' => $schema->integer()
                ->description('Id of the person it belongs to, from list_accounts_and_categories.'),
            'recurring' => $schema->boolean()
                ->description('Whether it repeats every month. False stops future repeats.'),
        ];
    }
}
