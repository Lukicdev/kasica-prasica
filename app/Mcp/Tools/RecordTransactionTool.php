<?php

namespace App\Mcp\Tools;

use App\Actions\Transactions\CreateTransaction;
use App\Catalogs\TransactionCatalog;
use App\Enums\TransactionType;
use App\Mcp\Concerns\ReadsTransactionInput;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;

abstract class RecordTransactionTool extends Tool
{
    use ReadsTransactionInput;

    abstract protected function type(): TransactionType;

    /**
     * Handle the tool request.
     */
    public function handle(
        Request $request,
        CreateTransaction $create,
        TransactionCatalog $catalog,
    ): Response|ResponseFactory {
        $user = $request->user();

        if (! $user instanceof User) {
            return Response::error('Authentication required.');
        }

        Gate::authorize('create', Transaction::class);

        $given = $this->given($request->validate([
            'amount' => ['required', 'regex:/^-?\d{1,13}(\.\d{1,2})?$/'],
            'account_id' => ['required', 'integer'],
            'category_id' => ['required', 'integer'],
            ...$this->optionalRules($user),
        ], $this->transactionMessages()));

        $amount = $this->positiveAmount($given['amount'], $this->type());
        $account = $this->findAccount($user, $given['account_id']);
        $category = $this->findCategory($user, $given['category_id']);
        $person = isset($given['person_id']) ? $this->findPerson($user, $given['person_id']) : $user;

        $transaction = $create->handle($account, $user, [
            'type' => $this->type(),
            'amount' => $amount,
            'currency' => strtoupper((string) ($given['currency'] ?? $account->currency)),
            'booked_on' => (string) ($given['booked_on'] ?? now()->toDateString()),
            'note' => isset($given['note']) ? (string) $given['note'] : null,
            'person' => $person,
            'category' => $category,
            'recurring' => (bool) ($given['recurring'] ?? false),
        ]);

        return Response::structured($catalog->detail($transaction, $user));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        $kind = $this->type()->value;

        return [
            'amount' => $schema->string()
                ->description('Amount in the account currency, or in currency when that is given, greater than zero, with up to two decimal places and no thousands separator.')
                ->pattern('^\d{1,13}(\.\d{1,2})?$')
                ->required(),
            'account_id' => $schema->integer()
                ->description('Id of an active account, from list_accounts_and_categories.')
                ->required(),
            'category_id' => $schema->integer()
                ->description("Id of an active {$kind} category, from list_accounts_and_categories.")
                ->required(),
            'booked_on' => $schema->string()
                ->description('Date as YYYY-MM-DD. Omit for today.')
                ->format('date'),
            'note' => $schema->string()
                ->description('Short note, such as the shop or what it was for.')
                ->max(1000),
            'currency' => $schema->string()
                ->description('Code of an enabled currency, such as EUR, when the amount is not in the account currency. Omit for the account currency.'),
            'person_id' => $schema->integer()
                ->description('Id of the person it belongs to, from list_accounts_and_categories. Omit for the signed-in member.'),
            'recurring' => $schema->boolean()
                ->description('True only when the user says it repeats every month. Omit otherwise.'),
        ];
    }
}
