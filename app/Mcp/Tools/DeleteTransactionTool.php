<?php

namespace App\Mcp\Tools;

use App\Actions\Transactions\DeleteTransaction;
use App\Models\Transaction;
use App\Models\User;
use App\Money\AccountBalance;
use App\Money\MoneyFormatter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('delete_transaction')]
#[Title('Delete transaction')]
#[Description('Permanently deletes one transaction of any type from the authenticated member\'s workspace and returns the new account balance. It cannot be undone. Takes the transaction id from list_transactions. Tell the user the date, amount and category of the transaction and get their confirmation before calling this. To fix a mistake in an income or expense, use update_transaction instead. Deleting a repeating transaction also stops its future repeats.')]
#[IsOpenWorld(false)]
#[IsDestructive]
#[IsIdempotent]
class DeleteTransactionTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(
        Request $request,
        DeleteTransaction $delete,
        AccountBalance $balances,
        MoneyFormatter $formatter,
    ): Response {
        $user = $request->user();

        if (! $user instanceof User) {
            return Response::error('Authentication required.');
        }

        $validated = $request->validate([
            'transaction_id' => ['required', 'integer'],
        ]);

        $transaction = Transaction::query()
            ->whereBelongsTo($user->workspace)
            ->with(['account', 'destinationAccount'])
            ->whereKey($validated['transaction_id'])
            ->first();

        if (! $transaction instanceof Transaction) {
            return Response::error('Choose a transaction from list_transactions.');
        }

        Gate::authorize('delete', $transaction);

        $amount = $formatter->format((string) $transaction->amount, $transaction->currency);
        $lines = ["Deleted: {$transaction->typeLabel()} {$amount} on {$transaction->booked_on->toDateString()} (id {$transaction->id})."];

        $delete->handle($transaction, $user);

        foreach (array_filter([$transaction->account, $transaction->destinationAccount]) as $account) {
            $lines[] = "{$account->name} is now {$formatter->format($balances->of($account), $account->currency)}.";
        }

        return Response::text(implode("\n", $lines));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'transaction_id' => $schema->integer()
                ->description('Id of the transaction, from list_transactions.')
                ->required(),
        ];
    }
}
