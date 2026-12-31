<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\CreateExpenseTool;
use App\Mcp\Tools\CreateIncomeTool;
use App\Mcp\Tools\DeleteTransactionTool;
use App\Mcp\Tools\GetOverviewTool;
use App\Mcp\Tools\ListAccountsAndCategoriesTool;
use App\Mcp\Tools\ListTransactionsTool;
use App\Mcp\Tools\UpdateTransactionTool;
use Laravel\Mcp\Enums\CacheScope;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Cacheable;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\Tool;

#[Name('Kasica Prasica')]
#[Version('1.0.0')]
#[Cacheable(ttlMs: 0, scope: CacheScope::Private)]
#[Instructions('Private household budget for the authenticated member. get_overview returns a text summary of that member\'s workspace month: income, spending, savings rate, current balance, the balance change over the month, and expense categories with their ids and budgets. create_expense and create_income record a transaction in that workspace. Each takes an amount, an account id, and a category id of the matching kind, and optionally a date, note, currency, person, and monthly repeat. Without those, the date is today and the signed-in member is the person. list_transactions finds the transactions of a month and their ids. update_transaction changes an income or expense. delete_transaction removes a transaction for good, so confirm with the user first. Never ask the user for an id: call list_accounts_and_categories and match the names they use. If several names match, or none does, ask which one by name. If no account is mentioned, use the only account when there is just one, and otherwise ask which account.')]
class KasicaServer extends Server
{
    /**
     * The tools registered with this MCP server.
     *
     * @var array<int, class-string<Tool>>
     */
    protected array $tools = [
        GetOverviewTool::class,
        ListAccountsAndCategoriesTool::class,
        ListTransactionsTool::class,
        CreateExpenseTool::class,
        CreateIncomeTool::class,
        UpdateTransactionTool::class,
        DeleteTransactionTool::class,
    ];
}
