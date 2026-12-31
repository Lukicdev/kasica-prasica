<?php

namespace App\Mcp\Tools;

use App\Enums\CategoryKind;
use App\Models\Account;
use App\Models\Category;
use App\Models\User;
use App\Money\AccountBalance;
use App\Money\MoneyFormatter;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_accounts_and_categories')]
#[Title('List accounts and categories')]
#[Description('Lists the accounts and categories that can be used for a new transaction, the people in the household, as text with their ids, and the enabled currencies. Use it to turn a name into the id that the transaction tools take.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
class ListAccountsAndCategoriesTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request, AccountBalance $balances, MoneyFormatter $formatter): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return Response::error('Authentication required.');
        }

        Gate::authorize('viewAny', Account::class);
        Gate::authorize('viewAny', Category::class);

        $accounts = Account::query()
            ->whereBelongsTo($user->workspace)
            ->selectable()
            ->orderBy('name')
            ->orderBy('id')
            ->get();
        $categories = Category::query()
            ->whereBelongsTo($user->workspace)
            ->selectable()
            ->ordered()
            ->get();
        $amounts = $balances->forAccounts($accounts);

        $sections = [
            $this->section('Accounts', array_values($accounts->map(
                fn (Account $account): string => "{$account->name} (id {$account->id}): {$account->type->label()}, {$formatter->format($amounts[$account->id], $account->currency)}",
            )->all())),
        ];

        foreach ([CategoryKind::Expense, CategoryKind::Income] as $kind) {
            $sections[] = $this->section(ucfirst($kind->value).' categories', array_values($categories
                ->where('kind', $kind)
                ->map(fn (Category $category): string => "{$category->choiceLabel()} (id {$category->id})")
                ->all()));
        }

        $people = User::query()
            ->whereBelongsTo($user->workspace)
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name']);

        $sections[] = $this->section('People', array_values($people->map(
            fn (User $person): string => "{$person->name} (id {$person->id})".($person->is($user) ? ', signed in' : ''),
        )->all()));
        $sections[] = $this->section('Currencies', array_values(
            $user->workspace->currencies()->orderBy('code')->pluck('code')->all(),
        ));

        return Response::text(implode("\n\n", $sections));
    }

    /**
     * @param  list<string>  $rows
     */
    private function section(string $title, array $rows): string
    {
        $lines = $rows === [] ? ['None'] : $rows;

        return "{$title}:\n- ".implode("\n- ", $lines);
    }
}
