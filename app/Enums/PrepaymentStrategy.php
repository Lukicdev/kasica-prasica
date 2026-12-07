<?php

namespace App\Enums;

/**
 * What a prepayment changes. Shorten keeps the monthly payment and ends the
 * loan sooner. Lower keeps the end date and lowers the payment. New payment
 * sets the payment by hand, and the end date follows from it.
 */
enum PrepaymentStrategy: string
{
    case Shorten = 'shorten';
    case Lower = 'lower';
    case NewPayment = 'new_payment';

    public function label(): string
    {
        return match ($this) {
            self::Shorten => 'Keep the payment, end sooner',
            self::Lower => 'Keep the end date, pay less each month',
            self::NewPayment => 'Set a new monthly payment',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $strategy): array => [
            'value' => $strategy->value,
            'label' => $strategy->label(),
        ], self::cases());
    }
}
