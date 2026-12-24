<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\StoreBankRequest;
use App\Models\Accounting\Bank;
use App\Models\Accounting\CashTransaction;
use App\Services\FinanceBankService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BankController extends Controller
{

    public function __construct(
        private readonly FinanceBankService $bankService
    ) {
    }
    public function index(Request $request): Response
    {
        $user = $request->user();
        $keyword = $request->string('keyword')->trim()->toString();

        $banks = Bank::query()
            ->cashAndBank()
            ->forUserTenant($user)
            ->when($keyword !== '', fn($q) => $q->where(
                fn($sub) =>
                    $sub->where('name', 'like', "%{$keyword}%")
                        ->orWhere('sub', 'like', "%{$keyword}%")
            ))
            ->orderBy('name')
            ->paginate((int) $request->input('per_page', 15))
            ->withQueryString();

        $subOptions = Bank::query()
            ->cashAndBank()
            ->forUserTenant($user)
            ->whereNotNull('sub')
            ->distinct()
            ->pluck('sub');

        return Inertia::render('Bank/Bank', [
            'banks' => $banks,
            'subOptions' => $subOptions,
            'filters' => ['keyword' => $keyword],
        ]);
    }

    public function transactions(Request $request, Bank $bank): Response
    {
        $startDate = $request->input('start_date') ?: now('Asia/Jakarta')->toDateString();
        $endDate = $request->input('end_date') ?: now('Asia/Jakarta')->toDateString();

        $transactions = CashTransaction::query()
            ->forBank($bank->id)
            ->whereDate('created_date', '>=', $startDate)
            ->whereDate('created_date', '<=', $endDate)
            ->orderByDesc('createdate')
            ->paginate((int) $request->input('per_page', 20))
            ->withQueryString();

        return Inertia::render('Bank/BankTransactions', [
            'bank' => $bank,
            'transactions' => $transactions,
            'filters' => ['start_date' => $startDate, 'end_date' => $endDate],
        ]);
    }
    public function store(StoreBankRequest $request): RedirectResponse
    {
        $this->bankService->saveBank(null, $request->validated(), $request->user());

        return back()->with('success', 'Akun Kas & Bank berhasil ditambahkan.');
    }

    public function update(StoreBankRequest $request, Bank $bank): RedirectResponse
    {
        $this->bankService->saveBank($bank->id, $request->validated(), $request->user());

        return back()->with('success', 'Akun Kas & Bank berhasil diperbarui.');
    }

    public function destroy(Request $request, Bank $bank): RedirectResponse
    {
        $this->bankService->deleteBank($bank->id, $request->user());

        return back()->with('success', 'Akun Kas & Bank berhasil dihapus.');
    }

    public function uploadQris(Request $request, Bank $bank): RedirectResponse
    {
        $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,gif', 'max:2048'],
        ]);

        $this->bankService->saveQrisImage($bank, $request->file('image'));

        return back()->with('success', 'Gambar QRIS berhasil diperbarui');
    }

    public function options(Request $request): JsonResponse
    {
        $existId = array_filter(explode(',', (string) $request->input('bankid_exist', '')));

        $banks = Bank::query()
            ->activeAccounts()
            ->forUserTenant($request->user())
            ->when(!empty($existId), fn($q) => $q->whereNotIn('id', $existId))
            ->orderBy('name')
            ->get(['id', 'name', 'balance']);

        return response()->json(['banks' => $banks]);
    }
}
