<?php

namespace App\Mcp\Tools;

use App\Catalogs\TransactionCatalog;
use App\Enums\TransactionType;
use App\Mcp\Concerns\ReadsTransactionInput;
use App\Models\Transaction;
use App\Models\User;
use App\Queries\TransactionFilters;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_transactions')]
#[Title('List transactions')]
#[Description('Lists one month of transactions in the authenticated member\'s workspace as text, newest first, with the ids that update_transaction and delete_transaction take. Covers income, expenses, refunds, transfers and balance adjustments. Can be narrowed by type, category, account, person, or text in the note. The total covers every matching transaction, not only the page shown. Uses the current month when month is omitted, so call it once per month to look further back.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
class ListTransactionsTool extends Tool
{
    use ReadsTransactionInput;

    /**
     * Handle the tool request.
     */
    public function handle(Request $request, TransactionCatalog $catalog): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return Response::error('Authentication required.');
        }

        Gate::authorize('viewAny', Transaction::class);

        $given = $this->given($request->validate([
            'month' => ['nullable', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'type' => ['nullable', Rule::enum(TransactionType::class)],
            'category_id' => ['nullable', 'integer'],
            'account_id' => ['nullable', 'integer'],
            'person_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ], [
            ...$this->transactionMessages(),
            'month.regex' => 'Enter a month as YYYY-MM.',
        ]));

        // The catalog drops filters it does not know, which would list
        // everything. Looking the ids up first turns that into an error.
        return Response::text($this->text($catalog->list($user, new TransactionFilters(
            month: (string) ($given['month'] ?? now()->format('Y-m')),
            type: isset($given['type']) ? TransactionType::from($given['type']) : null,
            categoryId: isset($given['category_id']) ? $this->findCategory($user, $given['category_id'])->id : null,
            accountId: isset($given['account_id']) ? $this->findAccount($user, $given['account_id'])->id : null,
            personId: isset($given['person_id']) ? $this->findPerson($user, $given['person_id'])->id : null,
            currency: null,
            search: trim((string) ($given['search'] ?? '')),
            sort: 'date',
            direction: 'desc',
            page: (int) ($given['page'] ?? 1),
        ))));
    }

    /**
     * @param  array{
     *     month: array<string, string>,
     *     transactions: list<array<string, mixed>>,
     *     pagination: array<string, int|null>,
     *     total: array<string, mixed>,
     *     pending: list<array<string, mixed>>,
     *     ...
     * }  $page
     */
    private function text(array $page): string
    {
        $pagination = $page['pagination'];

        $lines = [
            "Transactions for {$page['month']['label']} ({$page['month']['value']})",
            "Matching: {$pagination['total']}, page {$pagination['current_page']} of {$pagination['last_page']}",
            "{$page['total']['caption']}: {$page['total']['formatted']}",
        ];

        if ($page['pending'] !== []) {
            $lines[] = 'Repeating transactions waiting to be confirmed in the app, not listed or counted here: '.count($page['pending']);
        }

        $lines[] = '';

        foreach ($page['transactions'] as $row) {
            $lines[] = $this->line($row);
        }

        if ($page['transactions'] === []) {
            $lines[] = '- None';
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function line(array $row): string
    {
        $amount = $row['amount']['formatted'];

        if ($row['amount']['original_formatted'] !== null) {
            $amount .= " (entered as {$row['amount']['original_formatted']})";
        }

        $parts = array_filter([
            $row['category'],
            $row['destination'] === null ? $row['account'] : "{$row['account']} to {$row['destination']}",
            $row['person'],
            $row['repeats'] ? 'repeats monthly' : null,
            $row['note'] === null ? null : 'note: "'.Str::squish($row['note']).'"',
        ], fn (?string $part): bool => $part !== null);

        return "- {$row['date']} (id {$row['id']}): {$row['type_label']} {$amount}, ".implode(', ', $parts);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'month' => $schema->string()
                ->description('Calendar month as YYYY-MM. Omit for the current month.')
                ->pattern('^\d{4}-(0[1-9]|1[0-2])$'),
            'type' => $schema->string()
                ->description('Only this type. Refunds are expenses.')
                ->enum(array_column(TransactionType::cases(), 'value')),
            'category_id' => $schema->integer()
                ->description('Only this category, from list_accounts_and_categories or get_overview.'),
            'account_id' => $schema->integer()
                ->description('Only this account, including transfers into it, from list_accounts_and_categories.'),
            'person_id' => $schema->integer()
                ->description('Only this person, from list_accounts_and_categories.'),
            'search' => $schema->string()
                ->description('Text to find in the note. It does not search category or account names, so use their ids for those.')
                ->max(100),
            'page' => $schema->integer()
                ->description('Page of results, starting at 1.')
                ->min(1),
        ];
    }
}
