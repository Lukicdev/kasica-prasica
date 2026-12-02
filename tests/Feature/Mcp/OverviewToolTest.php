<?php

use App\Actions\Transactions\CreateTransaction;
use App\Enums\TransactionType;
use App\Mcp\Servers\KasicaServer;
use App\Mcp\Tools\GetOverviewTool;
use App\Models\Account;
use App\Models\BudgetMonth;
use App\Models\Category;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function () {
    $directory = storage_path('framework/testing/passport');

    File::ensureDirectoryExists($directory);
    Passport::loadKeysFrom($directory);

    if (is_file(Passport::keyPath('oauth-private.key')) && is_file(Passport::keyPath('oauth-public.key'))) {
        return;
    }

    putenv('RANDFILE='.$directory.'/openssl.rnd');
    putenv('HOME='.$directory);

    Artisan::call('passport:keys', [
        '--force' => true,
        '--length' => 2048,
    ]);
});

test('guests cannot call the mcp server', function () {
    postMcp('tools/list')
        ->assertUnauthorized()
        ->assertHeader('WWW-Authenticate');
});

test('unverified members cannot call the mcp server', function () {
    $user = User::factory()->unverified()->create();

    Passport::actingAs($user, ['mcp:use']);

    postMcp('tools/call', [
        'name' => 'get_overview',
        'arguments' => [],
    ])->assertForbidden();
});

test('tokens without the mcp scope cannot call the mcp server', function () {
    Passport::actingAs(User::factory()->create(), []);

    postMcp('tools/call', [
        'name' => 'get_overview',
        'arguments' => [],
    ])->assertForbidden();
});

test('oauth clients cannot register an outside redirect', function () {
    $this->postJson('/oauth/register', [
        'client_name' => 'Elsewhere',
        'redirect_uris' => ['https://evil.example/callback'],
    ])->assertBadRequest()
        ->assertJsonPath('error', 'invalid_redirect_uri');
});

test('oauth clients can register a cursor redirect', function () {
    $this->postJson('/oauth/register', [
        'client_name' => 'Cursor',
        'redirect_uris' => ['cursor://anysphere.cursor-mcp/callback'],
    ])->assertCreated()
        ->assertJsonPath('scope', 'mcp:use');
});

test('get_overview requires an authenticated member', function () {
    KasicaServer::tool(GetOverviewTool::class)
        ->assertHasErrors(['Authentication required.']);
});

test('get_overview returns the month overview as text for the member workspace', function () {
    $this->travelTo('2026-10-20');
    $user = User::factory()->create();
    $account = Account::factory()->create(['name' => 'Wallet']);
    $groceries = Category::query()->where('name', 'Groceries')->firstOrFail();

    app(CreateTransaction::class)->handle($account, $user, [
        'type' => TransactionType::Expense,
        'amount' => '12.50',
        'currency' => 'RSD',
        'booked_on' => '2026-10-20',
        'category' => $groceries,
        'note' => 'Market',
    ]);

    $expected = [
        'Overview for October 2026 (2026-10)',
        'Spent: 12.50 RSD',
        'Savings rate: none (no income)',
        'Current balance: ',
        'Balance change in the month: -12.50 RSD',
        "- Groceries (id {$groceries->id}): 12.50 RSD spent, no budget",
    ];

    KasicaServer::actingAs($user)->tools()
        ->assertRegistered(GetOverviewTool::class);

    KasicaServer::actingAs($user)
        ->tool(GetOverviewTool::class, ['month' => '2026-10'])
        ->assertOk()
        ->assertSee($expected);

    KasicaServer::actingAs($user)
        ->tool(GetOverviewTool::class)
        ->assertOk()
        ->assertSee($expected);

    $other = Workspace::factory()->create(['name' => 'Other']);
    $outsider = User::factory()->create(['workspace_id' => $other->id]);

    KasicaServer::actingAs($outsider)
        ->tool(GetOverviewTool::class, ['month' => '2026-10'])
        ->assertOk()
        ->assertSee('Spent: 0.00 EUR')
        ->assertDontSee('12.50');

    Passport::actingAs($user, ['mcp:use']);

    $response = postMcp('tools/call', [
        'name' => 'get_overview',
        'arguments' => ['month' => '2026-10'],
    ])->assertOk()
        ->assertJsonPath('result.content.0.type', 'text')
        ->assertJsonMissingPath('result.structuredContent');

    expect($response->json('result.content.0.text'))->toContain('Spent: 12.50 RSD');
});

test('get_overview shows budgets and the savings rate', function () {
    $this->travelTo('2026-10-20');
    $user = User::factory()->create();
    $account = Account::factory()->create();
    $groceries = Category::query()->where('name', 'Groceries')->firstOrFail();
    $salary = Category::factory()->income()->create();

    BudgetMonth::query()->create([
        'workspace_id' => $user->workspace_id,
        'month' => '2026-10',
    ])->lines()->create(['category_id' => $groceries->id, 'amount' => '50.00']);

    foreach ([[TransactionType::Income, '100.00', $salary], [TransactionType::Expense, '25.00', $groceries]] as [$type, $amount, $category]) {
        app(CreateTransaction::class)->handle($account, $user, [
            'type' => $type,
            'amount' => $amount,
            'currency' => 'RSD',
            'booked_on' => '2026-10-20',
            'category' => $category,
        ]);
    }

    KasicaServer::actingAs($user)
        ->tool(GetOverviewTool::class)
        ->assertOk()
        ->assertSee([
            'Income: 100.00 RSD',
            'Savings rate: 75%',
            'Projected spending by month end: 38.75 RSD',
            "- Groceries (id {$groceries->id}): 25.00 RSD spent of 50.00 RSD (50%), Under budget",
        ]);
});

test('get_overview rejects a month that is not YYYY-MM', function () {
    $user = User::factory()->create();

    KasicaServer::actingAs($user)
        ->tool(GetOverviewTool::class, ['month' => '2026-13'])
        ->assertHasErrors();
});

/**
 * @param  array<string, mixed>  $params
 */
function postMcp(string $method, array $params = []): TestResponse
{
    $headers = [
        'MCP-Protocol-Version' => '2025-11-25',
        'Mcp-Method' => $method,
    ];

    if (isset($params['name']) && is_string($params['name'])) {
        $headers['Mcp-Name'] = $params['name'];
    }

    return test()->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => $method,
        'params' => $params,
    ], $headers);
}
