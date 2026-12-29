<?php

use App\Enums\TransactionType;
use App\Models\Account;
use App\Models\Asset;
use App\Models\BudgetMonth;
use App\Models\Category;
use App\Models\CategoryBudget;
use App\Models\Loan;
use App\Models\LoanEvent;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('guests cannot view insights', function () {
    $this->get(route('insights.index'))->assertRedirect(route('login'));
});

test('unverified users cannot view insights', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get(route('insights.index'))
        ->assertRedirect(route('verification.notice'));
});

test('trends cover the last twelve months', function () {
    $this->travelTo('2026-10-20');
    $user = User::factory()->create();
    $account = Account::factory()->create();
    $groceries = Category::query()->where('name', 'Groceries')->firstOrFail();
    $salary = Category::query()->where('name', 'Salary')->firstOrFail();

    recordTransaction($account, $user, [
        'type' => TransactionType::Income,
        'category' => $salary,
        'amount' => '200.00',
        'booked_on' => '2026-05-02',
    ]);
    recordTransaction($account, $user, [
        'category' => $groceries,
        'amount' => '30.00',
        'booked_on' => '2026-10-02',
    ]);
    recordTransaction($account, $user, [
        'category' => $groceries,
        'amount' => '10.00',
        'booked_on' => '2025-11-15',
    ]);
    Transaction::factory()->create([
        'workspace_id' => $user->workspace_id,
        'account_id' => $account->id,
        'type' => TransactionType::Transfer,
        'amount' => '999.00',
        'account_amount' => '999.00',
        'base_amount' => '999.00',
        'booked_on' => '2026-10-04',
    ]);

    $this->actingAs($user)
        ->get(route('insights.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('insights/index')
            ->missing('comparison')
            ->where('period.label', 'Nov 2025 – Oct 2026')
            ->where('period.by', 'month')
            ->where('trends.points', function ($months): bool {
                $values = collect($months)->pluck('value')->all();
                $may = collect($months)->firstWhere('value', '2026-05');
                $october = collect($months)->firstWhere('value', '2026-10');
                $november = collect($months)->firstWhere('value', '2025-11');

                return $values === [
                    '2025-11', '2025-12', '2026-01', '2026-02', '2026-03', '2026-04',
                    '2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10',
                ]
                    && is_array($november)
                    && $november['spent']['base_amount'] === '10.00'
                    && $months[0]['short_label'] === 'Nov 2025'
                    && is_array($may)
                    && $may['income']['base_amount'] === '200.00'
                    && $may['spent']['base_amount'] === '0.00'
                    && is_array($october)
                    && $october['income']['base_amount'] === '0.00'
                    && $october['spent']['base_amount'] === '30.00';
            }));
});

test('averages cover the months of the chosen period', function () {
    $this->travelTo('2026-10-20');
    $user = User::factory()->create();
    $account = Account::factory()->create();
    $groceries = Category::query()->where('name', 'Groceries')->firstOrFail();
    $salary = Category::query()->where('name', 'Salary')->firstOrFail();
    $unbudgeted = Category::factory()->create(['name' => 'Unbudgeted']);
    $idle = Category::factory()->create(['name' => 'Idle']);

    recordTransaction($account, $user, [
        'type' => TransactionType::Income,
        'category' => $salary,
        'amount' => '1200.00',
        'booked_on' => '2026-05-02',
    ]);
    recordTransaction($account, $user, [
        'category' => $groceries,
        'amount' => '60.00',
        'booked_on' => '2025-10-01',
    ]);
    recordTransaction($account, $user, [
        'category' => $unbudgeted,
        'amount' => '120.00',
        'booked_on' => '2026-03-10',
    ]);
    recordTransaction($account, $user, [
        'category' => $groceries,
        'amount' => '50.00',
        'booked_on' => '2025-09-30',
    ]);
    recordTransaction($account, $user, [
        'category' => $groceries,
        'amount' => '500.00',
        'booked_on' => '2026-10-02',
    ]);

    foreach ([[$groceries, '2026-08'], [$idle, '2026-09'], [$unbudgeted, '2026-10']] as [$category, $month]) {
        CategoryBudget::factory()->create([
            'budget_month_id' => BudgetMonth::query()->firstOrCreate([
                'workspace_id' => $user->workspace_id,
                'month' => $month,
            ])->id,
            'category_id' => $category->id,
            'amount' => '100.00',
        ]);
    }

    $this->actingAs($user)
        ->get(route('insights.index', ['range' => '1y', 'date' => '2026-09-01']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('averages.from.value', '2025-10')
            ->where('averages.through.value', '2026-09')
            ->where('averages.months', 12)
            ->where('averages.categories', function ($rows): bool {
                $rows = collect($rows)->keyBy('name');

                return $rows['Groceries']['spent']['base_amount'] === '5.00'
                    && $rows['Groceries']['budget']['base_amount'] === '100.00'
                    && $rows['Groceries']['budget_percent'] === 5
                    && $rows['Groceries']['status'] === 'under'
                    && $rows['Idle']['budget']['base_amount'] === '100.00'
                    && $rows['Idle']['budget_percent'] === 0
                    && $rows['Unbudgeted']['spent']['base_amount'] === '10.00'
                    && $rows['Unbudgeted']['budget']['base_amount'] === '0.00'
                    && $rows['Unbudgeted']['budget_percent'] === null;
            }));
});

test('averages start at the first recorded month', function () {
    $this->travelTo('2026-11-26');
    $user = User::factory()->create();
    $account = Account::factory()->create();
    $salary = Category::query()->where('name', 'Salary')->firstOrFail();

    foreach (['2026-07-05' => '400.00', '2026-08-05' => '600.00', '2026-09-05' => '500.00', '2026-10-05' => '500.00', '2026-11-05' => '9000.00'] as $date => $amount) {
        recordTransaction($account, $user, [
            'type' => TransactionType::Income,
            'category' => $salary,
            'amount' => $amount,
            'booked_on' => $date,
        ]);
    }

    $this->actingAs($user)
        ->get(route('insights.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('averages.from.value', '2026-07')
            ->where('averages.through.value', '2026-10')
            ->where('averages.months', 4));
});

test('income per category averages each month and shares all income', function () {
    $this->travelTo('2026-10-20');
    $user = User::factory()->create();
    $account = Account::factory()->create();
    $salary = Category::query()->where('name', 'Salary')->firstOrFail();
    $groceries = Category::query()->where('name', 'Groceries')->firstOrFail();
    $sideGig = Category::factory()->income()->create(['name' => 'Side gig']);
    Category::factory()->income()->archived()->create(['name' => 'Gone']);

    foreach ([[$salary, '2026-07-05', '900.00'], [$salary, '2026-08-05', '900.00'], [$salary, '2026-09-05', '900.00'], [$sideGig, '2026-08-20', '300.00'], [null, '2026-09-25', '600.00'], [$salary, '2026-10-05', '9000.00']] as [$category, $date, $amount]) {
        recordTransaction($account, $user, [
            'type' => TransactionType::Income,
            'category' => $category,
            'amount' => $amount,
            'booked_on' => $date,
        ]);
    }

    recordTransaction($account, $user, [
        'category' => $groceries,
        'amount' => '450.00',
        'booked_on' => '2026-08-10',
    ]);
    $sideGig->update(['archived_at' => now()]);

    $this->actingAs($user)
        ->get(route('insights.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('averages.months', 3)
            ->where('averages.income.base_amount', '1200.00')
            ->where('averages.spent.base_amount', '150.00')
            ->where('averages.income_categories', function ($rows): bool {
                $rows = collect($rows);
                $named = $rows->keyBy('name');

                return $rows->pluck('name')->all() === ['Salary', 'Side gig', 'Uncategorised']
                    && $named['Salary']['earned']['base_amount'] === '900.00'
                    && $named['Salary']['share'] === 75
                    && $named['Side gig']['earned']['base_amount'] === '100.00'
                    && $named['Side gig']['archived'] === true
                    && $named['Side gig']['share'] === 8
                    && $named['Uncategorised']['id'] === null
                    && $named['Uncategorised']['earned']['base_amount'] === '200.00'
                    && $named['Uncategorised']['share'] === 17;
            }));
});

test('income per person averages each month and splits it by category', function () {
    $this->travelTo('2026-10-20');
    $ana = User::factory()->create(['name' => 'Ana']);
    $marko = User::factory()->create(['name' => 'Marko']);
    $account = Account::factory()->create();
    $salary = Category::query()->where('name', 'Salary')->firstOrFail();

    $freelance = Category::factory()->income()->create(['name' => 'Freelance']);

    foreach ([[$marko, $salary, '2026-08-05', '400.00'], [$marko, $freelance, '2026-09-15', '200.00'], [$ana, $salary, '2026-08-05', '900.00'], [$ana, $salary, '2026-09-05', '900.00'], [$marko, $salary, '2026-10-05', '9000.00']] as [$person, $category, $date, $amount]) {
        recordTransaction($account, $ana, [
            'type' => TransactionType::Income,
            'category' => $category,
            'person' => $person,
            'amount' => $amount,
            'booked_on' => $date,
        ]);
    }

    $unassigned = recordTransaction($account, $ana, [
        'type' => TransactionType::Income,
        'category' => $salary,
        'amount' => '300.00',
        'booked_on' => '2026-09-10',
    ]);
    $unassigned->update(['person_id' => null]);

    recordTransaction($account, $marko, [
        'category' => Category::query()->where('name', 'Groceries')->firstOrFail(),
        'person' => $marko,
        'amount' => '450.00',
        'booked_on' => '2026-08-10',
    ]);

    $this->actingAs($ana)
        ->get(route('insights.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('averages.months', 2)
            ->where('averages.income.base_amount', '1350.00')
            ->where('averages.spent.base_amount', '225.00')
            ->where('averages.income_people', function ($rows): bool {
                $rows = collect($rows);
                $named = $rows->keyBy('name');

                return $rows->pluck('name')->all() === ['Ana', 'Marko', 'Unassigned']
                    && $named['Ana']['earned']['base_amount'] === '900.00'
                    && $named['Ana']['share'] === 67
                    && $named['Marko']['earned']['base_amount'] === '300.00'
                    && $named['Marko']['share'] === 22
                    && collect($named['Ana']['categories'])->pluck('name')->all() === ['Salary']
                    && $named['Ana']['categories'][0]['earned']['base_amount'] === '900.00'
                    && $named['Ana']['categories'][0]['share'] === 100
                    && collect($named['Marko']['categories'])->pluck('name')->all() === ['Salary', 'Freelance']
                    && $named['Marko']['categories'][0]['earned']['base_amount'] === '200.00'
                    && $named['Marko']['categories'][0]['share'] === 67
                    && $named['Marko']['categories'][1]['earned']['base_amount'] === '100.00'
                    && $named['Marko']['categories'][1]['share'] === 33
                    && $named['Unassigned']['id'] === null
                    && $named['Unassigned']['earned']['base_amount'] === '150.00'
                    && $named['Unassigned']['share'] === 11;
            }));
});

test('categories have no budget without budgets', function () {
    $this->travelTo('2026-10-20');
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('insights.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('averages.categories', fn ($rows): bool => collect($rows)->every(
                fn (array $row): bool => $row['budget_percent'] === null && $row['budget']['base_amount'] === '0.00',
            )));
});

test('income vs expenses totals the period and compares it with the one before', function () {
    $this->travelTo('2026-12-08');
    $user = User::factory()->create();
    $account = Account::factory()->create();
    $salary = Category::query()->where('name', 'Salary')->firstOrFail();
    $groceries = Category::query()->where('name', 'Groceries')->firstOrFail();

    foreach (['2026-10-31' => '999.00', '2026-11-05' => '300.00', '2026-11-20' => '200.00', '2026-12-01' => '9000.00'] as $date => $amount) {
        recordTransaction($account, $user, [
            'type' => TransactionType::Income,
            'category' => $salary,
            'amount' => $amount,
            'booked_on' => $date,
        ]);
    }

    foreach (['2026-10-15' => '400.00', '2026-11-10' => '650.00'] as $date => $amount) {
        recordTransaction($account, $user, [
            'category' => $groceries,
            'amount' => $amount,
            'booked_on' => $date,
        ]);
    }

    $this->actingAs($user)
        ->get(route('insights.index', ['range' => 'custom', 'from' => '2026-11-01', 'to' => '2026-11-30']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('trends.summary.income.base_amount', '500.00')
            ->where('trends.summary.spent.base_amount', '650.00')
            ->where('trends.summary.net.base_amount', '-150.00')
            ->where('trends.summary.net.negative', true)
            ->where('trends.summary.change.base_amount', '-749.00'));
});

test('net worth is accounts plus assets at each month', function () {
    $this->travelTo('2026-10-20');
    $user = User::factory()->displaysIn('EUR')->create();
    $cash = Account::factory()->create([
        'opening_balance' => '1000.00',
        'opening_balance_on' => '2026-05-01',
    ]);
    Account::factory()->archived()->create([
        'opening_balance' => '50.00',
        'opening_balance_on' => '2026-01-01',
    ]);
    Account::factory()->inCurrency('EUR')->create([
        'opening_balance' => '10.00',
        'opening_balance_on' => '2026-09-01',
    ]);
    $pocket = Account::factory()->create([
        'opening_balance' => '0.00',
        'opening_balance_on' => '2026-06-01',
    ]);
    Account::factory()->create([
        'workspace_id' => Workspace::factory()->create()->id,
        'opening_balance' => '50000.00',
        'opening_balance_on' => '2020-01-01',
    ]);

    $salary = Category::query()->where('name', 'Salary')->firstOrFail();
    $groceries = Category::query()->where('name', 'Groceries')->firstOrFail();

    recordTransaction($cash, $user, [
        'type' => TransactionType::Income,
        'category' => $salary,
        'amount' => '200.00',
        'booked_on' => '2026-05-02',
    ]);
    recordTransaction($cash, $user, [
        'category' => $groceries,
        'amount' => '30.00',
        'booked_on' => '2026-10-02',
    ]);
    recordTransaction($cash, $user, [
        'category' => $groceries,
        'amount' => '999.00',
        'booked_on' => '2026-10-21',
    ]);
    Transaction::factory()->create([
        'workspace_id' => $user->workspace_id,
        'account_id' => $cash->id,
        'destination_account_id' => $pocket->id,
        'type' => TransactionType::Transfer,
        'amount' => '100.00',
        'account_amount' => '100.00',
        'destination_amount' => '100.00',
        'base_amount' => '100.00',
        'booked_on' => '2026-06-15',
    ]);
    Asset::factory()->create([
        'value' => '5000.00',
        'valued_on' => '2026-08-15',
    ]);
    Asset::factory()->create([
        'value' => '99999.00',
        'valued_on' => '2026-11-01',
    ]);

    $this->actingAs($user)
        ->get(route('insights.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('net_worth.previous.month', 'September 2026')
            ->where('net_worth.previous.day', 20)
            ->where('net_worth.previous.balance.base_amount', '7425.00')
            ->where('net_worth.previous.balance.formatted', '63.19 EUR')
            ->where('net_worth.previous.balance.original_formatted', '7,425.00 RSD')
            ->where('net_worth.previous.percent', 0)
            ->where('net_worth.points', function ($months): bool {
                $amounts = collect($months)->mapWithKeys(fn ($month) => [
                    $month['value'] => $month['net_worth']['base_amount'],
                ]);
                $october = collect($months)->firstWhere('value', '2026-10');

                return count($months) === 12
                    && $months[0]['short_label'] === 'Nov 2025'
                    && $amounts->only([
                        '2025-11', '2025-12', '2026-01', '2026-04', '2026-05',
                        '2026-06', '2026-07', '2026-08', '2026-09', '2026-10',
                    ])->all() === [
                        '2025-11' => '0.00',
                        '2025-12' => '0.00',
                        '2026-01' => '50.00',
                        '2026-04' => '50.00',
                        '2026-05' => '1250.00',
                        '2026-06' => '1250.00',
                        '2026-07' => '1250.00',
                        '2026-08' => '6250.00',
                        '2026-09' => '7425.00',
                        '2026-10' => '7395.00',
                    ]
                    && is_array($october)
                    && $october['net_worth']['formatted'] === '62.94 EUR'
                    && $october['net_worth']['original_formatted'] === '7,395.00 RSD';
            }));
});

test('net worth subtracts what is owed on loans', function () {
    $this->travelTo('2026-10-20');
    $user = User::factory()->create();
    Account::factory()->create([
        'opening_balance' => '200000.00',
        'opening_balance_on' => '2026-01-01',
    ]);
    $loan = Loan::factory()->create([
        'principal' => '120000.00',
        'annual_rate' => '0',
        'term_months' => 12,
        'started_on' => '2026-03-15',
    ]);
    LoanEvent::factory()->create([
        'loan_id' => $loan->id,
        'occurred_on' => '2026-08-01',
        'amount' => '20000.00',
    ]);
    Loan::factory()->create([
        'workspace_id' => Workspace::factory()->create()->id,
        'principal' => '999999.00',
    ]);

    $this->actingAs($user)
        ->get(route('insights.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('net_worth.previous.balance.base_amount', '160000.00')
            ->where('net_worth.points', function ($months): bool {
                $rows = collect($months)->keyBy('value');

                return $rows['2026-02']['net_worth']['base_amount'] === '200000.00'
                    && $rows['2026-02']['debt']['base_amount'] === '0.00'
                    && $rows['2026-03']['net_worth']['base_amount'] === '80000.00'
                    && $rows['2026-04']['debt']['base_amount'] === '110000.00'
                    && $rows['2026-08']['debt']['base_amount'] === '50000.00'
                    && $rows['2026-10']['net_worth']['base_amount'] === '170000.00';
            }));
});

test('net worth summary compares the end of the period with its start', function () {
    $this->travelTo('2026-10-20');
    $user = User::factory()->create();
    Account::factory()->create([
        'opening_balance' => '200000.00',
        'opening_balance_on' => '2026-01-01',
    ]);
    Loan::factory()->create([
        'principal' => '120000.00',
        'annual_rate' => '0',
        'term_months' => 12,
        'started_on' => '2026-03-15',
    ]);

    $this->actingAs($user)
        ->get(route('insights.index', ['range' => 'custom', 'from' => '2026-04-01', 'to' => '2026-10-20']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('net_worth.summary.net_worth.base_amount', '150000.00')
            ->where('net_worth.summary.assets.base_amount', '200000.00')
            ->where('net_worth.summary.liabilities.base_amount', '50000.00')
            ->where('net_worth.summary.change.base_amount', '70000.00')
            ->where('net_worth.summary.percent', 87.5));
});

test('trend figures follow the display currency', function () {
    $this->travelTo('2026-10-20');
    $user = User::factory()->displaysIn('EUR')->create();
    $account = Account::factory()->create();
    $groceries = Category::query()->where('name', 'Groceries')->firstOrFail();

    recordTransaction($account, $user, [
        'category' => $groceries,
        'amount' => '10.00',
        'currency' => 'EUR',
        'booked_on' => '2026-10-02',
    ]);
    recordTransaction($account, $user, [
        'category' => $groceries,
        'amount' => '100.00',
        'booked_on' => '2026-10-03',
    ]);
    recordTransaction($account, $user, [
        'category' => $groceries,
        'amount' => '-20.00',
        'booked_on' => '2026-10-04',
    ]);

    $this->actingAs($user)
        ->get(route('insights.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('trends.points', function ($months): bool {
                $october = collect($months)->firstWhere('value', '2026-10');

                return is_array($october)
                    && $october['spent']['formatted'] === '10.68 EUR'
                    && $october['spent']['original_formatted'] === '1,255.00 RSD';
            }));
});

test('this month is bucketed by day through today', function () {
    $this->travelTo('2026-12-08');
    $user = User::factory()->create();
    $account = Account::factory()->create([
        'opening_balance' => '100.00',
        'opening_balance_on' => '2026-11-01',
    ]);
    $groceries = Category::query()->where('name', 'Groceries')->firstOrFail();

    recordTransaction($account, $user, [
        'category' => $groceries,
        'amount' => '30.00',
        'booked_on' => '2026-12-03',
    ]);
    recordTransaction($account, $user, [
        'category' => $groceries,
        'amount' => '5.00',
        'booked_on' => '2026-11-30',
    ]);

    $this->actingAs($user)
        ->get(route('insights.index', ['range' => 'this_month']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('period.range', 'this_month')
            ->where('period.by', 'day')
            ->where('period.label', 'December 2026')
            ->where('period.from', '2026-12-01')
            ->where('period.to', '2026-12-08')
            ->where('period.previous', ['range' => 'this_month', 'date' => '2026-11-01', 'by' => 'day'])
            ->where('period.next', null)
            ->where('trends.points', function ($points): bool {
                $rows = collect($points)->keyBy('value');

                return count($points) === 8
                    && $points[0]['short_label'] === 'Dec 1'
                    && $rows['2026-12-03']['spent']['base_amount'] === '30.00'
                    && $rows['2026-12-02']['spent']['base_amount'] === '0.00';
            })
            ->where('net_worth.points', function ($points): bool {
                $rows = collect($points)->keyBy('value');

                return $rows['2026-12-02']['net_worth']['base_amount'] === '95.00'
                    && $rows['2026-12-08']['net_worth']['base_amount'] === '65.00';
            }));
});

test('the previous period can be browsed and moved forward again', function () {
    $this->travelTo('2026-12-08');
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('insights.index', ['range' => '6m', 'date' => '2026-06-01', 'by' => 'month']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('period.label', 'Jan – Jun 2026')
            ->where('period.previous', ['range' => '6m', 'date' => '2025-12-01', 'by' => 'month'])
            ->where('period.next', ['range' => '6m', 'date' => '2026-12-01', 'by' => 'month'])
            ->where('trends.points', fn ($points): bool => collect($points)->pluck('value')->all() === [
                '2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06',
            ]));
});

test('last month and year to date cover their own windows', function () {
    $this->travelTo('2026-12-08');
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('insights.index', ['range' => 'last_month']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('period.label', 'November 2026')
            ->where('period.to', '2026-11-30')
            ->where('period.next', null));

    $this->actingAs($user)
        ->get(route('insights.index', ['range' => 'ytd', 'by' => 'week']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('period.label', 'Jan 1 – Dec 8, 2026')
            ->where('period.previous', ['range' => 'ytd', 'date' => '2025-12-31', 'by' => 'week'])
            ->where('trends.points.0.value', '2025-12-29')
            ->where('trends.points.0.label', 'Week of December 29, 2025'));

    $this->actingAs($user)
        ->get(route('insights.index', ['range' => 'ytd', 'date' => '2025-12-31', 'by' => 'year']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('period.label', '2025')
            ->where('period.next', ['range' => 'ytd', 'by' => 'year'])
            ->where('trends.points', fn ($points): bool => count($points) === 1 && $points[0]['value'] === '2025'));
});

test('a custom range is shifted by its own length', function () {
    $this->travelTo('2026-12-08');
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('insights.index', ['range' => 'custom', 'from' => '2026-11-10', 'to' => '2026-11-19']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('period.range', 'custom')
            ->where('period.by', 'day')
            ->where('period.label', 'Nov 10 – Nov 19, 2026')
            ->where('period.previous', ['range' => 'custom', 'from' => '2026-10-31', 'to' => '2026-11-09', 'by' => 'day'])
            ->where('period.next', ['range' => 'custom', 'from' => '2026-11-20', 'to' => '2026-11-29', 'by' => 'day'])
            ->where('trends.points', fn ($points): bool => count($points) === 10));
});

test('an unknown period falls back to the last twelve months', function () {
    $this->travelTo('2026-12-08');
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('insights.index', ['range' => 'custom', 'from' => 'nope', 'by' => 'hour']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('period.range', '1y')
            ->where('period.by', 'month')
            ->where('period.label', 'Jan – Dec 2026')
            ->where('trends.points', fn ($points): bool => count($points) === 12));
});

test('averages leave out the running month unless it is the only one', function () {
    $this->travelTo('2026-12-08');
    $user = User::factory()->create();
    $account = Account::factory()->create();
    $groceries = Category::query()->where('name', 'Groceries')->firstOrFail();

    foreach (['2026-10-05' => '40.00', '2026-11-05' => '60.00', '2026-12-03' => '900.00'] as $date => $amount) {
        recordTransaction($account, $user, [
            'category' => $groceries,
            'amount' => $amount,
            'booked_on' => $date,
        ]);
    }

    $this->actingAs($user)
        ->get(route('insights.index', ['range' => '6m']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('averages.from.value', '2026-10')
            ->where('averages.through.value', '2026-11')
            ->where('averages.months', 2)
            ->where('averages.categories', fn ($rows): bool => collect($rows)->firstWhere('name', 'Groceries')['spent']['base_amount'] === '50.00'));

    $this->actingAs($user)
        ->get(route('insights.index', ['range' => 'this_month']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('averages.from.value', '2026-12')
            ->where('averages.months', 1)
            ->where('averages.categories', fn ($rows): bool => collect($rows)->firstWhere('name', 'Groceries')['spent']['base_amount'] === '900.00'));
});

test('averages over a custom range only count its own days', function () {
    $this->travelTo('2026-12-08');
    $user = User::factory()->create();
    $account = Account::factory()->create();
    $groceries = Category::query()->where('name', 'Groceries')->firstOrFail();

    foreach (['2026-11-05' => '7.00', '2026-11-12' => '30.00', '2026-11-25' => '11.00'] as $date => $amount) {
        recordTransaction($account, $user, [
            'category' => $groceries,
            'amount' => $amount,
            'booked_on' => $date,
        ]);
    }

    $this->actingAs($user)
        ->get(route('insights.index', ['range' => 'custom', 'from' => '2026-11-10', 'to' => '2026-11-19']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('averages.from.value', '2026-11')
            ->where('averages.months', 1)
            ->where('averages.categories', fn ($rows): bool => collect($rows)->firstWhere('name', 'Groceries')['spent']['base_amount'] === '30.00'));
});

test('the last day of the period is included', function () {
    $this->travelTo('2026-12-08');
    $user = User::factory()->create();
    $account = Account::factory()->create();
    $salary = Category::query()->where('name', 'Salary')->firstOrFail();

    foreach (['2026-11-13' => '100.00', '2026-11-30' => '250.00', '2026-12-01' => '9000.00'] as $date => $amount) {
        recordTransaction($account, $user, [
            'type' => TransactionType::Income,
            'category' => $salary,
            'amount' => $amount,
            'booked_on' => $date,
        ]);
    }

    $this->actingAs($user)
        ->get(route('insights.index', ['range' => 'last_month']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('averages.months', 1)
            ->where('trends.summary.income.base_amount', '350.00')
            ->where('trends.points', function ($points): bool {
                $rows = collect($points)->keyBy('value');

                return count($points) === 30
                    && $rows['2026-11-30']['income']['base_amount'] === '250.00';
            }));

    $this->actingAs($user)
        ->get(route('insights.index', ['range' => 'custom', 'from' => '2026-11-13', 'to' => '2026-11-30']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('trends.summary.income.base_amount', '350.00'));
});

test('categories average spending and budgets per month', function () {
    $this->travelTo('2026-12-08');
    $user = User::factory()->create();
    $account = Account::factory()->create();
    $groceries = Category::query()->where('name', 'Groceries')->firstOrFail();

    foreach (['2026-09' => '100.00', '2026-10' => '100.00', '2026-11' => '150.00', '2026-12' => '200.00'] as $month => $amount) {
        CategoryBudget::factory()->create([
            'budget_month_id' => BudgetMonth::query()->firstOrCreate([
                'workspace_id' => $user->workspace_id,
                'month' => $month,
            ])->id,
            'category_id' => $groceries->id,
            'amount' => $amount,
        ]);
    }

    foreach (['2026-09-30' => '999.00', '2026-10-01' => '120.00', '2026-11-30' => '180.00', '2026-12-08' => '150.00'] as $date => $amount) {
        recordTransaction($account, $user, [
            'category' => $groceries,
            'amount' => $amount,
            'booked_on' => $date,
        ]);
    }

    recordTransaction($account, $user, [
        'category' => null,
        'amount' => '25.00',
        'booked_on' => '2026-11-15',
    ]);

    $this->actingAs($user)
        ->get(route('insights.index', ['range' => 'custom', 'from' => '2026-10-01', 'to' => '2026-12-31']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('averages.categories', function ($rows): bool {
                $rows = collect($rows)->keyBy('name');

                return $rows['Groceries']['spent']['base_amount'] === '150.00'
                    && $rows['Groceries']['budget']['base_amount'] === '125.00'
                    && $rows['Groceries']['budget_percent'] === 120
                    && $rows['Groceries']['status'] === 'over'
                    && $rows['Uncategorised']['spent']['base_amount'] === '12.50';
            }));

    $this->actingAs($user)
        ->get(route('insights.index', ['range' => '1y']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('averages.months', 3)
            ->where('averages.categories', function ($rows): bool {
                $groceries = collect($rows)->firstWhere('name', 'Groceries');

                return $groceries['spent']['base_amount'] === '433.00'
                    && $groceries['budget']['base_amount'] === '116.67'
                    && $groceries['budget_percent'] === 371;
            }));

    $this->actingAs($user)
        ->get(route('insights.index', ['range' => 'last_month']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('averages.categories', function ($rows): bool {
                $groceries = collect($rows)->firstWhere('name', 'Groceries');

                return $groceries['spent']['base_amount'] === '180.00'
                    && $groceries['budget']['base_amount'] === '150.00'
                    && $groceries['budget_percent'] === 120
                    && $groceries['status'] === 'over';
            }));
});

test('money map balances sources and uses with what is left over', function () {
    $this->travelTo('2026-10-20');
    $user = User::factory()->create();
    $account = Account::factory()->create();
    $salary = Category::query()->where('name', 'Salary')->firstOrFail();
    $groceries = Category::query()->where('name', 'Groceries')->firstOrFail();
    $medical = Category::factory()->create(['name' => 'Clinic', 'color' => 'rose']);

    recordTransaction($account, $user, [
        'type' => TransactionType::Income,
        'category' => $salary,
        'amount' => '900.00',
        'booked_on' => '2026-10-20',
    ]);

    foreach ([[$groceries, '200.00', '2026-10-05'], [$groceries, '-50.00', '2026-10-06'], [null, '250.00', '2026-10-07'], [$medical, '-100.00', '2026-10-08'], [$groceries, '999.00', '2026-09-30']] as [$category, $amount, $date]) {
        recordTransaction($account, $user, [
            'category' => $category,
            'amount' => $amount,
            'booked_on' => $date,
        ]);
    }

    Transaction::factory()->create([
        'workspace_id' => $user->workspace_id,
        'account_id' => $account->id,
        'type' => TransactionType::Transfer,
        'amount' => '999.00',
        'account_amount' => '999.00',
        'base_amount' => '999.00',
        'booked_on' => '2026-10-04',
    ]);

    $rows = fn ($rows): array => collect($rows)
        ->map(fn (array $row): array => [$row['kind'], $row['name'], $row['amount']['base_amount'], $row['share']])
        ->all();

    $this->actingAs($user)
        ->get(route('insights.index', ['range' => 'this_month']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('money_map.total.base_amount', '1000.00')
            ->where('money_map.sources', fn ($sources): bool => $rows($sources) === [
                ['income', 'Salary', '900.00', 90],
                ['refund', 'Clinic refunds', '100.00', 10],
            ])
            ->where('money_map.uses', fn ($uses): bool => $rows($uses) === [
                ['expense', 'Uncategorised', '250.00', 25],
                ['expense', 'Groceries', '150.00', 15],
                ['left_over', 'Left over', '600.00', 60],
            ]));
});

test('money map covers overspending with a shortfall', function () {
    $this->travelTo('2026-10-20');
    $user = User::factory()->create();
    $account = Account::factory()->create();

    recordTransaction($account, $user, [
        'type' => TransactionType::Income,
        'category' => Category::query()->where('name', 'Salary')->firstOrFail(),
        'amount' => '300.00',
        'booked_on' => '2026-10-02',
    ]);
    recordTransaction($account, $user, [
        'category' => Category::query()->where('name', 'Groceries')->firstOrFail(),
        'amount' => '400.00',
        'booked_on' => '2026-10-03',
    ]);

    $this->actingAs($user)
        ->get(route('insights.index', ['range' => 'this_month']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('money_map.total.base_amount', '400.00')
            ->where('money_map.sources.0.name', 'Salary')
            ->where('money_map.sources.1.kind', 'shortfall')
            ->where('money_map.sources.1.amount.base_amount', '100.00')
            ->has('money_map.uses', 1));
});

test('money map is empty without income or spending', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('insights.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('money_map.total.base_amount', '0.00')
            ->where('money_map.sources', [])
            ->where('money_map.uses', []));
});
