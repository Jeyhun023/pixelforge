<?php

namespace App\Http\Controllers;

use App\Billing\CreditWallet;
use App\Billing\Money;
use App\Http\Resources\CreditTransactionResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CreditController extends Controller
{
    private const int PER_PAGE = 20;

    public function index(Request $request): Response
    {
        return Inertia::render('credits/Index', [
            'amounts' => CreditWallet::PURCHASE_AMOUNTS,
            'transactions' => CreditTransactionResource::collection(
                $request->user()->creditTransactions()->with('generation')->latest('id')->paginate(self::PER_PAGE),
            ),
        ]);
    }

    /**
     * A fake purchase: adds credits without taking any payment.
     */
    public function store(Request $request, CreditWallet $wallet): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'integer', Rule::in(CreditWallet::PURCHASE_AMOUNTS)],
        ]);

        $purchase = $wallet->purchase($request->user(), (int) $validated['amount']);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Added '.Money::display($purchase->amount_nanos, 2).' in credits.',
        ]);

        return back();
    }
}
