<?php

namespace App\Models;

use Database\Factories\LoanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Money the household owes, repaid in equal monthly payments. The balance is
 * never stored: it follows from the terms, the prepayments, and the latest
 * statement balance. See LoanSchedule.
 *
 * The loan starts on started_on with the full principal owed. Payments fall
 * on the same day of each following month, or the last day of a shorter one.
 * Payment is the monthly amount when the bank's figure differs from the
 * calculated one. When it is empty, the annuity payment is used.
 *
 * @property int $id
 * @property int $workspace_id
 * @property string $name
 * @property string|null $icon
 * @property string $currency
 * @property string $principal
 * @property string $annual_rate
 * @property int $term_months
 * @property Carbon $started_on
 * @property string|null $payment
 * @property string|null $note
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Workspace $workspace
 * @property-read User|null $editor
 * @property-read Collection<int, LoanEvent> $events
 */
#[Fillable([
    'workspace_id',
    'name',
    'icon',
    'currency',
    'principal',
    'annual_rate',
    'term_months',
    'started_on',
    'payment',
    'note',
    'created_by',
    'updated_by',
])]
class Loan extends Model
{
    /** @use HasFactory<LoanFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'principal' => 'decimal:2',
            'annual_rate' => 'decimal:4',
            'term_months' => 'integer',
            'started_on' => 'date',
            'payment' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * @return HasMany<LoanEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(LoanEvent::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
