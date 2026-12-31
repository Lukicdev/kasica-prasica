<?php

use App\Enums\TransactionType;
use App\Mcp\Servers\KasicaServer;
use App\Mcp\Tools\DeleteTransactionTool;
use App\Mcp\Tools\ListTransactionsTool;
use App\Mcp\Tools\UpdateTransactionTool;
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
})->with([ListTransactionsTool::class, UpdateTransactionTool::class, DeleteTransactionTool::class]);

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

test('update_transaction changes only the given fields', function () {
    $user = User::factory()->create();
    $partner = User::factory()->create();
    $category = Category::factory()->create();
    $transaction = Transaction::factory()->repeating()->create([
        'account_id' => Account::factory()->create()->id,
        'category_id' => $category->id,
        'person_id' => $partner->id,
        'note' => 'Pharmacy',
    ]);

    KasicaServer::actingAs($user)
        ->tool(UpdateTransactionTool::class, [
            'transaction_id' => $transaction->id,
            'amount' => '25.50',
        ])
        ->assertOk();

    $transaction->refresh();

    expect((string) $transaction->amount)->toBe('25.50')
        ->and((string) $transaction->account_amount)->toBe('25.50')
        ->and($transaction->type)->toBe(TransactionType::Expense)
        ->and($transaction->category_id)->toBe($category->id)
        ->and($transaction->person_id)->toBe($partner->id)
        ->and($transaction->booked_on->toDateString())->toBe('2026-10-02')
        ->and($transaction->note)->toBe('Pharmacy')
        ->and($transaction->repeats)->toBeTrue()
        ->and($transaction->updated_by)->toBe($user->id);
});

test('update_transaction returns the new account, category, and person', function () {
    $user = User::factory()->create();
    $partner = User::factory()->create(['name' => 'Grace']);
    $transaction = Transaction::factory()->create([
        'account_id' => Account::factory()->create()->id,
        'category_id' => Category::factory()->create()->id,
        'person_id' => $user->id,
        'note' => 'Wrong',
    ]);
    $account = Account::factory()->create(['name' => 'Card', 'opening_balance' => '100.00']);

    KasicaServer::actingAs($user)
        ->tool(UpdateTransactionTool::class, [
            'transaction_id' => $transaction->id,
            'account_id' => $account->id,
            'category_id' => Category::factory()->create(['name' => 'Health'])->id,
            'person_id' => $partner->id,
            'booked_on' => '2026-10-05',
            'note' => '',
        ])
        ->assertOk()
        ->assertStructuredContent(fn ($content) => $content
            ->where('account.name', 'Card')
            ->where('balance.amount', '90.00')
            ->where('category', 'Health')
            ->where('person', 'Grace')
            ->where('date', '2026-10-05')
            ->where('note', null)
            ->etc());
});

test('update_transaction keeps a refund a refund', function () {
    $user = User::factory()->create();
    $transaction = Transaction::factory()->create([
        'account_id' => Account::factory()->create()->id,
        'person_id' => $user->id,
        'amount' => '-10.00',
        'account_amount' => '-10.00',
        'base_amount' => '-10.00',
    ]);

    KasicaServer::actingAs($user)
        ->tool(UpdateTransactionTool::class, ['transaction_id' => $transaction->id, 'amount' => '15'])
        ->assertOk();

    expect((string) $transaction->refresh()->amount)->toBe('-15.00');
});

test('update_transaction rejects what it cannot change', function () {
    $user = User::factory()->create();
    $account = Account::factory()->create();
    $row = ['account_id' => $account->id, 'person_id' => $user->id];
    $expense = Transaction::factory()->create($row);
    $adjustment = Transaction::factory()->create([...$row, 'type' => TransactionType::Adjustment]);
    $foreign = foreignTransaction();

    $cases = [
        [['transaction_id' => $foreign->id, 'amount' => '99'], 'Choose a transaction from list_transactions.'],
        [['transaction_id' => $adjustment->id, 'amount' => '99'], 'Transfers and balance adjustments can only be changed in the app.'],
        [['transaction_id' => $expense->id], 'Give at least one field to change.'],
        [['transaction_id' => $expense->id, 'amount' => '-99'], 'Enter an amount greater than zero.'],
        [['transaction_id' => $expense->id, 'account_id' => $foreign->account_id], 'Choose an account.'],
        [['transaction_id' => $expense->id, 'category_id' => Category::factory()->income()->create()->id], 'Choose a category of the same kind.'],
    ];

    foreach ($cases as [$arguments, $message]) {
        KasicaServer::actingAs($user)
            ->tool(UpdateTransactionTool::class, $arguments)
            ->assertHasErrors([$message]);
    }

    expect(Transaction::query()->where('amount', '!=', '10.00')->count())->toBe(0);
});

test('delete_transaction deletes the transaction and returns the new balance', function () {
    $user = User::factory()->create();
    $transaction = Transaction::factory()->create([
        'account_id' => Account::factory()->create(['name' => 'Household cash', 'opening_balance' => '100.00'])->id,
        'person_id' => $user->id,
    ]);

    KasicaServer::actingAs($user)
        ->tool(DeleteTransactionTool::class, ['transaction_id' => $transaction->id])
        ->assertOk()
        ->assertSee([
            "Deleted: Expense 10.00 RSD on 2026-10-02 (id {$transaction->id}).",
            'Household cash is now 100.00 RSD.',
        ]);

    expect(Transaction::query()->count())->toBe(0);
});

test('delete_transaction cannot reach another workspace', function () {
    $user = User::factory()->create();
    $foreign = foreignTransaction();

    KasicaServer::actingAs($user)
        ->tool(DeleteTransactionTool::class, ['transaction_id' => $foreign->id])
        ->assertHasErrors(['Choose a transaction from list_transactions.']);

    expect(Transaction::query()->count())->toBe(1);
});
