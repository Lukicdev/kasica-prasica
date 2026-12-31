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

        $validated = $request->validate([
            'amount' => ['required', 'regex:/^-?\d{1,13}(\.\d{1,2})?$/'],
            'account_id' => ['required', 'integer'],
            'category_id' => ['required', 'integer'],
        ], $this->transactionMessages());

        $amount = $this->positiveAmount($validated['amount'], $this->type());
        $account = $this->findAccount($user, $validated['account_id']);
        $category = $this->findCategory($user, $validated['category_id']);

        $transaction = $create->handle($account, $user, [
            'type' => $this->type(),
            'amount' => $amount,
            'currency' => $account->currency,
            'booked_on' => now()->toDateString(),
            'category' => $category,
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
                ->description('Amount in the account currency, greater than zero, with up to two decimal places and no thousands separator.')
                ->pattern('^\d{1,13}(\.\d{1,2})?$')
                ->required(),
            'account_id' => $schema->integer()
                ->description('Id of an active account, from list_accounts_and_categories.')
                ->required(),
            'category_id' => $schema->integer()
                ->description("Id of an active {$kind} category, from list_accounts_and_categories.")
                ->required(),
        ];
    }
}
