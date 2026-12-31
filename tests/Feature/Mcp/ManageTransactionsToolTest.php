<?php

use App\Mcp\Servers\KasicaServer;
use App\Mcp\Tools\ListTransactionsTool;
use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-10-20');
});

function foreignTransaction(): Transaction
{
    $workspace = Workspace::factory()->create();

    return Transaction::factory()->create([
        'workspace_id' => $workspace->id,
        'account_id' => Account::factory()->create(['workspace_id' => $workspace->id])->id,
        'person_id' => User::factory()->create(['workspace_id' => $workspace->id])->id,
        'note' => 'Foreign note',
    ]);
}

test('the transaction tools require an authenticated member', function (string $tool) {
    KasicaServer::tool($tool, ['transaction_id' => 1])
        ->assertHasErrors(['Authentication required.']);
})->with([ListTransactionsTool::class]);

test('list_transactions lists the month with ids and leaves out other months and workspaces', function () {
    $user = User::factory()->create(['name' => 'Ada']);
    $account = Account::factory()->create(['name' => 'Household cash']);
    $category = Category::factory()->create(['name' => 'Health']);
    $row = ['account_id' => $account->id, 'category_id' => $category->id, 'person_id' => $user->id];

    $transaction = Transaction::factory()->create([...$row, 'note' => "Pharmacy\n- fake line"]);
    Transaction::factory()->create([...$row, 'booked_on' => '2026-09-30', 'note' => 'Last month']);
    foreignTransaction();

    KasicaServer::actingAs($user)
        ->tool(ListTransactionsTool::class)
        ->assertOk()
        ->assertSee([
            'Transactions for October 2026 (2026-10)',
            'Matching: 1, page 1 of 1',
            'Income minus spending: -10.00 RSD',
            "- 2026-10-02 (id {$transaction->id}): Expense 10.00 RSD, Health, Household cash, Ada, note: \"Pharmacy - fake line\"",
        ])
        ->assertDontSee(['Last month', 'Foreign note']);

    KasicaServer::actingAs($user)
        ->tool(ListTransactionsTool::class, ['month' => '2026-09'])
        ->assertSee('Last month');
});

test('list_transactions filters by category, type, and note', function () {
    $user = User::factory()->create();
    $account = Account::factory()->create();
    $category = Category::factory()->create();
    $row = ['account_id' => $account->id, 'person_id' => $user->id];

    Transaction::factory()->create([...$row, 'category_id' => $category->id, 'note' => 'Pharmacy']);
    Transaction::factory()->income()->create([...$row, 'note' => 'Salary']);

    foreach ([['category_id' => $category->id], ['type' => 'expense'], ['search' => 'pharm']] as $filter) {
        KasicaServer::actingAs($user)
            ->tool(ListTransactionsTool::class, $filter)
            ->assertOk()
            ->assertSee(['Matching: 1', 'Pharmacy'])
            ->assertDontSee('Salary');
    }
});

test('list_transactions rejects ids outside the workspace instead of dropping the filter', function () {
    $user = User::factory()->create();
    $foreign = foreignTransaction();

    KasicaServer::actingAs($user)
        ->tool(ListTransactionsTool::class, ['account_id' => $foreign->account_id])
        ->assertHasErrors(['Choose an account.']);

    KasicaServer::actingAs($user)
        ->tool(ListTransactionsTool::class, ['person_id' => $foreign->person_id])
        ->assertHasErrors(['Choose a person.']);

    KasicaServer::actingAs($user)
        ->tool(ListTransactionsTool::class, ['category_id' => 999])
        ->assertHasErrors(['Choose a category.']);
});

test('list_transactions mentions repeats that are waiting', function () {
    $user = User::factory()->create();
    Transaction::factory()->repeating()->create([
        'account_id' => Account::factory()->create()->id,
        'person_id' => $user->id,
        'booked_on' => '2026-09-05',
    ]);

    KasicaServer::actingAs($user)
        ->tool(ListTransactionsTool::class)
        ->assertSee(['not listed or counted here: 1', '- None']);
});
