<?php

namespace App\Mcp\Tools;

use App\Catalogs\OverviewCatalog;
use App\Models\Transaction;
use App\Models\User;
use App\Support\CalendarMonth;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_overview')]
#[Title('Get overview')]
#[Description('Returns a text summary of the household month for the authenticated member: income, spending, savings rate, current balance, the balance change over the month, and each expense category with its id, spending, and budget. Uses the current month when month is omitted.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
class GetOverviewTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request, OverviewCatalog $overview): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return Response::error('Authentication required.');
        }

        $validated = $request->validate([
            'month' => ['sometimes', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
        ]);

        Gate::authorize('viewAny', Transaction::class);

        $month = $validated['month'] ?? '';

        return Response::text($this->text($overview->page(
            $user,
            CalendarMonth::fromQuery(is_string($month) ? $month : ''),
        )));
    }

    /**
     * @param  array{
     *     month: array<string, string>,
     *     expenses: array{rows: list<array<string, mixed>>},
     *     totals: array{income: array<string, mixed>, spent: array<string, mixed>},
     *     summary: array{savings_rate: int|null, pace: array<string, mixed>|null},
     *     flow: array{
     *         change: array<string, mixed>|null,
     *         previous: array{month: string, day: int, balance: array<string, mixed>, percent: int|null}|null,
     *         ...
     *     },
     *     balance: array<string, mixed>
     * }  $page
     */
    private function text(array $page): string
    {
        $summary = $page['summary'];
        $flow = $page['flow'];

        $lines = [
            "Overview for {$page['month']['label']} ({$page['month']['value']})",
            '',
            "Income: {$page['totals']['income']['formatted']}",
            "Spent: {$page['totals']['spent']['formatted']}",
            'Savings rate: '.($summary['savings_rate'] === null ? 'none (no income)' : "{$summary['savings_rate']}%"),
        ];

        if ($summary['pace'] !== null) {
            $lines[] = "Projected spending by month end: {$summary['pace']['formatted']}";
        }

        $lines[] = "Current balance: {$page['balance']['formatted']}";

        if ($flow['change'] !== null) {
            $lines[] = "Balance change in the month: {$flow['change']['formatted']}";
        }

        if ($flow['previous'] !== null) {
            $previous = $flow['previous'];
            $percent = $previous['percent'] === null ? '' : " (change since then: {$previous['percent']}%)";
            $lines[] = "Balance on day {$previous['day']} of {$previous['month']}: {$previous['balance']['formatted']}{$percent}";
        }

        $lines[] = '';
        $lines[] = 'Expense categories:';

        foreach ($page['expenses']['rows'] as $row) {
            $lines[] = $this->categoryLine($row);
        }

        if ($page['expenses']['rows'] === []) {
            $lines[] = '- None';
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function categoryLine(array $row): string
    {
        $id = $row['id'] === null ? '' : " (id {$row['id']})";
        $archived = $row['archived'] ? ' [archived]' : '';
        $spent = "{$row['spent']['formatted']} spent";

        if ($row['budget_percent'] === null) {
            return "- {$row['name']}{$id}{$archived}: {$spent}, no budget";
        }

        return "- {$row['name']}{$id}{$archived}: {$spent} of {$row['budget']['formatted']} ({$row['budget_percent']}%), {$row['status_label']}";
    }

    /**
     * Get the tool's input schema.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'month' => $schema->string()
                ->description('Calendar month as YYYY-MM. Omit for the current month.')
                ->pattern('^\d{4}-(0[1-9]|1[0-2])$'),
        ];
    }
}
