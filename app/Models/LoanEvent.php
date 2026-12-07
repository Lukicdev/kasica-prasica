<?php

namespace App\Models;

use App\Enums\LoanEventKind;
use App\Enums\PrepaymentStrategy;
use Database\Factories\LoanEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A prepayment or a statement balance on a loan. A future date is a plan:
 * the schedule already counts it, so the payoff date shows its effect.
 *
 * @property int $id
 * @property int $loan_id
 * @property LoanEventKind $kind
 * @property Carbon $occurred_on
 * @property string $amount
 * @property PrepaymentStrategy|null $strategy
 * @property string|null $new_payment
 * @property string|null $note
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Loan $loan
 */
#[Fillable([
    'loan_id',
    'kind',
    'occurred_on',
    'amount',
    'strategy',
    'new_payment',
    'note',
    'created_by',
])]
class LoanEvent extends Model
{
    /** @use HasFactory<LoanEventFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => LoanEventKind::class,
            'occurred_on' => 'date',
            'amount' => 'decimal:2',
            'strategy' => PrepaymentStrategy::class,
            'new_payment' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Loan, $this>
     */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }
}
