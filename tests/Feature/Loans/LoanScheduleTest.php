<?php

use App\Enums\PrepaymentStrategy;
use App\Models\Loan;
use App\Models\LoanEvent;
use App\Money\LoanSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function mortgage(array $overrides = []): Loan
{
    return Loan::factory()->inCurrency('EUR')->create([
        'principal' => '125000.00',
        'annual_rate' => '4.65',
        'term_months' => 360,
        'started_on' => '2025-11-30',
        'payment' => '644.53',
        ...$overrides,
    ]);
}

test('payments split into interest and principal each month', function () {
    $projection = app(LoanSchedule::class)->for(mortgage());

    expect($projection->rows[0])->toBe([
        'number' => 1,
        'date' => '2025-12-30',
        'payment' => '644.53',
        'interest' => '484.38',
        'principal' => '160.15',
        'balance' => '124839.85',
    ])
        ->and($projection->rows[2]['date'])->toBe('2026-02-28')
        ->and($projection->balanceOn('2025-11-29'))->toBe('0.00')
        ->and($projection->balanceOn('2025-11-30'))->toBe('125000.00')
        ->and($projection->balanceOn('2026-01-15'))->toBe('124839.85')
        ->and($projection->paidOff)->toBeTrue();
});

test('the payment is calculated when none is given', function () {
    $projection = app(LoanSchedule::class)->for(mortgage(['payment' => null]));

    expect($projection->originalPayment)->toBe('644.55')
        ->and($projection->rows)->toHaveCount(360)
        ->and($projection->payoffDate())->toBe('2055-11-30');
});

test('a statement balance replaces the calculated balance', function () {
    $loan = mortgage();
    LoanEvent::factory()->balance('123036.45')->create([
        'loan_id' => $loan->id,
        'occurred_on' => '2026-11-30',
    ]);

    $projection = app(LoanSchedule::class)->for($loan->fresh());

    expect($projection->balanceOn('2026-11-29'))->toBe('123203.77')
        ->and($projection->balanceOn('2026-11-30'))->toBe('123036.45')
        ->and($projection->rows[12]['interest'])->toBe('476.77');
});

test('a prepayment can shorten the loan, lower the payment, or set a new one', function (PrepaymentStrategy $strategy, ?string $newPayment, int $payments, string $payment) {
    $loan = mortgage();
    LoanEvent::factory()->create([
        'loan_id' => $loan->id,
        'occurred_on' => '2027-11-30',
        'amount' => '20000.00',
        'strategy' => $strategy,
        'new_payment' => $newPayment,
    ]);

    $projection = app(LoanSchedule::class)->for($loan->fresh());

    expect($projection->rows)->toHaveCount($payments)
        ->and($projection->paymentAfter('2027-11-30'))->toBe($payment)
        ->and($projection->balanceOn('2027-11-30'))->toBe('100980.03');
})->with([
    'shorten' => [PrepaymentStrategy::Shorten, null, 266, '644.53'],
    'lower' => [PrepaymentStrategy::Lower, null, 361, '537.99'],
    'new payment' => [PrepaymentStrategy::NewPayment, '600.00', 298, '600.00'],
]);

test('a prepayment larger than the balance pays the loan off', function () {
    $loan = mortgage();
    LoanEvent::factory()->create([
        'loan_id' => $loan->id,
        'occurred_on' => '2026-03-10',
        'amount' => '500000.00',
    ]);

    $projection = app(LoanSchedule::class)->for($loan->fresh());

    expect($projection->rows)->toHaveCount(3)
        ->and($projection->balanceOn('2026-03-10'))->toBe('0.00')
        ->and($projection->payoffDate())->toBe('2026-02-28');
});

test('a payment below the interest never pays off', function () {
    $loan = mortgage();
    LoanEvent::factory()->create([
        'loan_id' => $loan->id,
        'occurred_on' => '2026-01-10',
        'amount' => '0.00',
        'strategy' => PrepaymentStrategy::NewPayment,
        'new_payment' => '100.00',
    ]);

    $projection = app(LoanSchedule::class)->for($loan->fresh());

    expect($projection->paidOff)->toBeFalse()
        ->and($projection->payoffDate())->toBeNull()
        ->and($projection->rows)->toHaveCount(1);
});
