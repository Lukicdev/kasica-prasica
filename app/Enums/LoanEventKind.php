<?php

namespace App\Enums;

/**
 * Something that changes a loan's balance outside the regular schedule.
 * A prepayment pays off extra principal. A statement balance replaces the
 * calculated balance with the figure the bank reports, so rounding and
 * day-count differences do not build up.
 */
enum LoanEventKind: string
{
    case Prepayment = 'prepayment';
    case Balance = 'balance';

    public function label(): string
    {
        return match ($this) {
            self::Prepayment => 'Prepayment',
            self::Balance => 'Statement balance',
        };
    }
}
