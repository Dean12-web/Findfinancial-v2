<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\StoreBankTransferRequest;
use App\Models\Accounting\Bank;
use App\Services\FinanceBankService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BankTransferController extends Controller
{

    public function __construct(
        private readonly FinanceBankService $bankService
    ) {
    }
    public function create(Request $request, Bank $bank): Response
    {
        $destinations = Bank::query()
            ->activeAccounts()
            ->forUserTenant($request->user())
            ->where('id', '!=', $bank->id)
            ->orderBy('name')
            ->get(['id', 'name', 'balance']);

        return Inertia::render('Bank/BankTransfer', [
            'bankForm' => $bank,
            'destinations' => $destinations,
        ]);
    }

    public function store(StoreBankTransferRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $this->bankService->transfer(
            (int) $validated['bank_from_id'],
            (int) $validated['bank_destination_id'],
            (int) $validated['amount'],
            $validated['billing_date'],
            $validated['memo'] ?? null,
            $request->user()
        );

        return redirect()->route('bank.transactions', $validated['bank_from_id'])->with('success', 'Transfer antar rekening berhasil diproses.');
    }
}
