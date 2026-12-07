<?php

namespace App\Http\Controllers;

use App\Actions\Loans\CreateLoan;
use App\Actions\Loans\UpdateLoan;
use App\Catalogs\LoanCatalog;
use App\Enums\PrepaymentStrategy;
use App\Http\Requests\Loans\StoreLoanRequest;
use App\Http\Requests\Loans\UpdateLoanRequest;
use App\Models\Loan;
use App\Money\Decimal;
use App\Money\MoneyConverter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

class LoanController extends Controller
{
    public function __construct(private LoanCatalog $catalog) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        Gate::authorize('viewAny', Loan::class);

        $loans = Loan::query()
            ->whereBelongsTo($user->workspace)
            ->with('events')
            ->get();

        return Inertia::render('loans/index', $this->catalog->list(
            $loans,
            $user->display_currency,
            $user->workspace,
        ));
    }

    public function create(): Response
    {
        Gate::authorize('create', Loan::class);

        return Inertia::render('loans/create', [
            'today' => now()->toDateString(),
        ]);
    }

    public function store(StoreLoanRequest $request, CreateLoan $create): RedirectResponse
    {
        $loan = $create->handle($request->user(), $request->loanAttributes());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Loan created.']);

        return to_route('loans.show', $loan);
    }

    public function show(Request $request, Loan $loan): Response
    {
        Gate::authorize('view', $loan);

        $user = $request->user();

        return Inertia::render('loans/show', [
            'loan' => $this->catalog->detail(
                $loan,
                $user->display_currency,
                $user->workspace,
                $this->preview($request, $loan),
            ),
            'strategies' => PrepaymentStrategy::options(),
            'today' => now()->toDateString(),
        ]);
    }

    public function edit(Loan $loan): Response
    {
        Gate::authorize('update', $loan);

        return Inertia::render('loans/edit', [
            'loan' => $this->catalog->form($loan),
        ]);
    }

    public function update(UpdateLoanRequest $request, Loan $loan, UpdateLoan $update): RedirectResponse
    {
        $update->handle($loan, $request->user(), $request->loanAttributes());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Loan updated.']);

        return to_route('loans.show', $loan);
    }

    public function destroy(Loan $loan): RedirectResponse
    {
        Gate::authorize('delete', $loan);

        $loan->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Loan deleted.']);

        return to_route('loans.index');
    }

    /**
     * A prepayment to try out, from the query string. Invalid input shows no
     * preview rather than an error, because nothing is saved.
     *
     * @return array{on: string, amount: string, strategy: PrepaymentStrategy, new_payment: string|null}|null
     */
    private function preview(Request $request, Loan $loan): ?array
    {
        $input = $request->query('preview');

        if (! is_array($input)) {
            return null;
        }

        $validator = Validator::make($input, [
            'on' => ['required', 'date', 'after_or_equal:'.$loan->started_on->toDateString()],
            'amount' => ['required', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
            'strategy' => ['required', 'in:'.implode(',', array_column(PrepaymentStrategy::options(), 'value'))],
            'new_payment' => ['nullable', 'required_if:strategy,new_payment', 'regex:/^\d{1,13}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/'],
        ]);

        if ($validator->fails()) {
            return null;
        }

        /** @var array{on: string, amount: string, strategy: string, new_payment?: string|null} $valid */
        $valid = $validator->validated();
        $strategy = PrepaymentStrategy::from($valid['strategy']);

        return [
            'on' => $valid['on'],
            'amount' => Decimal::of($valid['amount'])->toString(MoneyConverter::SCALE),
            'strategy' => $strategy,
            'new_payment' => $strategy === PrepaymentStrategy::NewPayment && isset($valid['new_payment'])
                ? Decimal::of($valid['new_payment'])->toString(MoneyConverter::SCALE)
                : null,
        ];
    }
}
