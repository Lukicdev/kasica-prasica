<?php

use App\Enums\LoanEventKind;
use App\Enums\PrepaymentStrategy;
use App\Models\Loan;
use App\Models\LoanEvent;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function loanPayload(array $overrides = []): array
{
    return [
        'name' => 'Mortgage',
        'icon' => 'house',
        'currency' => 'EUR',
        'principal' => '125000',
        'annual_rate' => '4.65',
        'term_months' => '360',
        'started_on' => '2025-11-30',
        'payment' => '644.53',
        'note' => '',
        ...$overrides,
    ];
}

test('guests cannot view or change loans', function () {
    $loan = Loan::factory()->create();

    $this->get(route('loans.index'))->assertRedirect(route('login'));
    $this->get(route('loans.show', $loan))->assertRedirect(route('login'));
    $this->post(route('loans.store'), loanPayload())->assertRedirect(route('login'));
    $this->post(route('loans.events.store', $loan), [])->assertRedirect(route('login'));
});

test('a loan can be created', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('loans.store'), loanPayload())
        ->assertRedirect(route('loans.show', Loan::query()->firstOrFail()));

    $loan = Loan::query()->firstOrFail();

    expect($loan->workspace_id)->toBe($user->workspace_id)
        ->and($loan->principal)->toBe('125000.00')
        ->and($loan->annual_rate)->toBe('4.6500')
        ->and($loan->term_months)->toBe(360)
        ->and($loan->payment)->toBe('644.53')
        ->and($loan->created_by)->toBe($user->id);
});

test('loan input is validated', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('loans.store'), loanPayload([
            'principal' => '0',
            'annual_rate' => '4.123456',
            'term_months' => '0',
            'currency' => 'XXX',
        ]))
        ->assertSessionHasErrors(['principal', 'annual_rate', 'term_months', 'currency']);

    $this->actingAs($user)
        ->post(route('loans.store'), loanPayload(['payment' => '484.38']))
        ->assertSessionHasErrors(['payment' => 'The payment must be more than the first month\'s interest.']);

    expect(Loan::query()->count())->toBe(0);
});

test('the loan page shows what is owed and when it ends', function () {
    $this->travelTo('2026-12-07');
    $user = User::factory()->displaysIn('EUR')->create();
    $this->actingAs($user)->post(route('loans.store'), loanPayload());
    $loan = Loan::query()->firstOrFail();

    $this->actingAs($user)
        ->get(route('loans.show', $loan))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('loans/show')
            ->where('loan.balance.amount', '123036.65')
            ->where('loan.display_balance', null)
            ->where('loan.next_payment.amount.amount', '644.53')
            ->where('loan.payoff_label', '30 Dec 2055')
            ->where('loan.payments_left', 349)
            ->where('loan.events', [])
            ->where('loan.preview', null)
            ->has('loan.years', 31));
});

test('a prepayment can be previewed without saving it', function () {
    $this->travelTo('2026-12-07');
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('loans.store'), loanPayload());
    $loan = Loan::query()->firstOrFail();

    $this->actingAs($user)
        ->get(route('loans.show', [
            'loan' => $loan,
            'preview' => ['on' => '2027-11-30', 'amount' => '20000', 'strategy' => 'shorten'],
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('loan.preview.payoff_label', '30 Jan 2048')
            ->where('loan.preview.months_sooner', 95)
            ->where('loan.preview.time_sooner_label', '7 years 11 months')
            ->where('loan.preview.interest_saved.amount', '40885.40'));

    expect(LoanEvent::query()->count())->toBe(0);
});

test('prepayments and statement balances can be added and removed', function () {
    $this->travelTo('2026-12-07');
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('loans.store'), loanPayload());
    $loan = Loan::query()->firstOrFail();

    $this->actingAs($user)
        ->post(route('loans.events.store', $loan), [
            'kind' => 'balance',
            'occurred_on' => '2026-11-30',
            'amount' => '123036.45',
        ])
        ->assertRedirect(route('loans.show', $loan));

    $this->actingAs($user)
        ->post(route('loans.events.store', $loan), [
            'kind' => 'prepayment',
            'occurred_on' => '2027-06-15',
            'amount' => '10000',
            'strategy' => 'lower',
        ])
        ->assertRedirect(route('loans.show', $loan));

    $events = $loan->events()->orderBy('occurred_on')->get();

    expect($events)->toHaveCount(2)
        ->and($events[0]->kind)->toBe(LoanEventKind::Balance)
        ->and($events[0]->strategy)->toBeNull()
        ->and($events[1]->strategy)->toBe(PrepaymentStrategy::Lower);

    $this->actingAs($user)
        ->get(route('loans.show', $loan))
        ->assertInertia(fn (Assert $page) => $page
            ->where('loan.balance.amount', '123036.45')
            ->where('loan.events.0.planned', true)
            ->where('loan.events.1.planned', false)
            ->where('loan.saved.months_sooner', 0));

    $this->actingAs($user)
        ->delete(route('loans.events.destroy', [$loan, $events[1]]))
        ->assertRedirect(route('loans.show', $loan));

    expect($loan->events()->count())->toBe(1);
});

test('event input is validated', function () {
    $user = User::factory()->create();
    $loan = Loan::factory()->create(['started_on' => '2026-01-15']);

    $this->actingAs($user)
        ->post(route('loans.events.store', $loan), [
            'kind' => 'prepayment',
            'occurred_on' => '2025-12-31',
            'amount' => 'abc',
        ])
        ->assertSessionHasErrors(['occurred_on', 'amount', 'strategy']);

    $this->actingAs($user)
        ->post(route('loans.events.store', $loan), [
            'kind' => 'prepayment',
            'occurred_on' => '2026-03-01',
            'amount' => '100',
            'strategy' => 'new_payment',
        ])
        ->assertSessionHasErrors(['new_payment']);
});

test('loans in another workspace cannot be seen or changed', function () {
    $user = User::factory()->create();
    $other = Loan::factory()->create(['workspace_id' => Workspace::factory()->create()->id]);
    $event = LoanEvent::factory()->create(['loan_id' => $other->id]);

    $this->actingAs($user)->get(route('loans.show', $other))->assertForbidden();
    $this->actingAs($user)->put(route('loans.update', $other), loanPayload())->assertForbidden();
    $this->actingAs($user)->delete(route('loans.destroy', $other))->assertForbidden();
    $this->actingAs($user)->post(route('loans.events.store', $other), [
        'kind' => 'balance', 'occurred_on' => '2026-06-01', 'amount' => '1',
    ])->assertForbidden();
    $this->actingAs($user)->delete(route('loans.events.destroy', [$other, $event]))->assertForbidden();

    $this->actingAs($user)
        ->get(route('loans.index'))
        ->assertInertia(fn (Assert $page) => $page->where('loans', []));
});

test('a loan can be updated and deleted with its events', function () {
    $user = User::factory()->create();
    $loan = Loan::factory()->create();
    LoanEvent::factory()->create(['loan_id' => $loan->id]);

    $this->actingAs($user)
        ->put(route('loans.update', $loan), loanPayload(['name' => 'Home loan', 'payment' => '']))
        ->assertRedirect(route('loans.show', $loan));

    expect($loan->fresh()->name)->toBe('Home loan')
        ->and($loan->fresh()->payment)->toBeNull();

    $this->actingAs($user)
        ->delete(route('loans.destroy', $loan))
        ->assertRedirect(route('loans.index'));

    expect(Loan::query()->count())->toBe(0)
        ->and(LoanEvent::query()->count())->toBe(0);
});
