<?php

namespace App\Mcp\Tools;

use App\Enums\TransactionType;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('create_expense')]
#[Title('Create expense')]
#[Description('Records an expense in the authenticated member\'s workspace. Takes an amount, an account id, and an expense category id. Get the ids from list_accounts_and_categories by matching names, and do not ask the user for an id. If the account or category is unclear, ask by name before recording. The date is today, the amount uses the account currency, and the person is the signed-in member, unless the user says otherwise.')]
#[IsOpenWorld(false)]
#[IsDestructive(false)]
#[IsIdempotent(false)]
class CreateExpenseTool extends RecordTransactionTool
{
    protected function type(): TransactionType
    {
        return TransactionType::Expense;
    }
}
