<?php

namespace App\Http\Controllers;

use App\Actions\Loans\RecordLoanEvent;
use App\Enums\LoanEventKind;
use App\Http\Requests\Loans\StoreLoanEventRequest;
use App\Models\Loan;
use App\Models\LoanEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class LoanEventController extends Controller
{
    public function store(StoreLoanEventRequest $request, Loan $loan, RecordLoanEvent $record): RedirectResponse
    {
        $event = $record->handle($loan, $request->user(), $request->eventAttributes());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $event->kind === LoanEventKind::Prepayment ? 'Prepayment added.' : 'Statement balance added.',
        ]);

        return to_route('loans.show', $loan);
    }

    public function destroy(Loan $loan, LoanEvent $event): RedirectResponse
    {
        Gate::authorize('update', $loan);
        abort_unless($event->loan_id === $loan->id, 404);

        $event->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Entry removed.']);

        return to_route('loans.show', $loan);
    }
}
