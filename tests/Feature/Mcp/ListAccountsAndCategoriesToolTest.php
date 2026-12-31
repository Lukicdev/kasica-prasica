<?php

use App\Mcp\Servers\KasicaServer;
use App\Mcp\Tools\CreateIncomeTool;
use App\Mcp\Tools\ListAccountsAndCategoriesTool;
use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('list_accounts_and_categories requires an authenticated member', function () {
    KasicaServer::tool(ListAccountsAndCategoriesTool::class)
        ->assertHasErrors(['Authentication required.']);
});

test('list_accounts_and_categories gives the ids of active accounts and categories', function () {
    $user = User::factory()->create();
    $account = Account::factory()->create(['name' => 'Household cash', 'opening_balance' => '1075.00']);
    $euro = Account::factory()->inCurrency('EUR')->create(['name' => 'Euro purse', 'opening_balance' => '900.00']);
    $expense = Category::factory()->create(['name' => 'Corner shop']);
    $income = Category::factory()->income()->create(['name' => 'Side job', 'description' => 'Weekends']);

    KasicaServer::actingAs($user)->tools()
        ->assertRegistered(ListAccountsAndCategoriesTool::class);

    KasicaServer::actingAs($user)
        ->tool(ListAccountsAndCategoriesTool::class)
        ->assertOk()
        ->assertSee([
            'Accounts:',
            "- Household cash (id {$account->id}): Cash, 1,075.00 RSD",
            "- Euro purse (id {$euro->id}): Cash, 900.00 EUR",
            'Expense categories:',
            "- Corner shop (id {$expense->id})",
            'Income categories:',
            "- Side job: Weekends (id {$income->id})",
            'People:',
            "- {$user->name} (id {$user->id}), signed in",
            'Currencies:',
            '- RSD',
        ]);

    KasicaServer::actingAs($user)
        ->tool(CreateIncomeTool::class, [
            'amount' => '10',
            'account_id' => $account->id,
            'category_id' => $income->id,
        ])
        ->assertOk();

    expect(Transaction::query()->count())->toBe(1);

    KasicaServer::actingAs($user)
        ->tool(ListAccountsAndCategoriesTool::class)
        ->assertSee("- Household cash (id {$account->id}): Cash, 1,085.00 RSD");
});

test('list_accounts_and_categories leaves out archived records and other workspaces', function () {
    $user = User::factory()->create();
    $other = Workspace::factory()->create();

    Account::factory()->archived()->create(['name' => 'Old wallet']);
    Category::factory()->archived()->create(['name' => 'Old category']);
    Account::factory()->create(['name' => 'Foreign wallet', 'workspace_id' => $other->id]);
    Category::factory()->create(['name' => 'Foreign category', 'workspace_id' => $other->id]);

    User::factory()->create(['name' => 'Foreign person', 'workspace_id' => $other->id]);

    KasicaServer::actingAs($user)
        ->tool(ListAccountsAndCategoriesTool::class)
        ->assertOk()
        ->assertSee("Accounts:\n- None")
        ->assertDontSee(['Old wallet', 'Old category', 'Foreign wallet', 'Foreign category', 'Foreign person']);
});
