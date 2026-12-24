<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\StoreCostAccountRequest;
use App\Models\Accounting\Bank;
use App\Services\FinanceBankService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CostAccountController extends Controller
{
    public function __construct(
        private readonly FinanceBankService $bankService
    ) {

    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        $userProjectId = (int) ($user->project_id ?: ($user->store?->project_id ?? 0));
        $keyword = $request->string('keyword')->trim()->toString();
        $category = $request->string('category')->trim()->toString();

        $accounts = Bank::query()
            ->forUserTenant($user)
            ->when($keyword !== '', fn($q) => $q->where(
                fn($sub) => $sub->where('name', 'like', "%{$keyword}%")
                    ->orWhere('sub', 'like', "%{$keyword}%")
            ))
            ->when($category !== '', fn($q) => $q->where('category', $category))
            ->orderBy('category')
            ->orderBy('name')
            ->paginate((int) $request->input('per_page', 15))
            ->withQueryString();

        $subOptions = Bank::query()
            ->forUserTenant($user)
            ->whereNotNull('sub')
            ->distinct()
            ->pluck('sub');

        $stores = DB::table('tb_store')
            ->where('project_id', $userProjectId)
            ->orderBy('name')
            ->get(['id', 'name']);

        return Inertia::render('CostAccount/CostAccount', [
            'accounts' => $accounts,
            'subOptions' => $subOptions,
            'stores' => $stores,
            'categories' => Bank::COA_CATEGORIES,
            'filters' => [
                'keyword' => $keyword,
                'category' => $category
            ],
        ]);
    }

    public function store(StoreCostAccountRequest $request): RedirectResponse
    {
        $this->bankService->saveBank(null, $request->validated(), $request->user(), allowCustomStore: true);

        return back()->with('success', 'Daftar akun berhasil ditambahkan.');
    }


    public function update(StoreCostAccountRequest $request, Bank $bank): RedirectResponse
    {
        $this->bankService->saveBank($bank->id, $request->validated(), $request->user(), allowCustomStore: true);

        return back()->with('success', 'Daftar akun berhasil diperbarui.');
    }

    public function destroy(Request $request, Bank $bank): RedirectResponse
    {
        $this->bankService->deleteBank($bank->id, $request->user());
        return back()->with('success', 'Daftar akun berhasil dihapus.');
    }

    public function options(Request $request): JsonResponse
    {
        $existIds = array_filter(explode(',', (string) $request->input('bankid_exist', '')));

        $accounts = Bank::query()
            ->nonCashAccounts()
            ->forUserTenant($request->user())
            ->when(!empty($existIds), fn($q) => $q->whereNotIn('id', $existIds))
            ->orderBy('name')
            ->get(['id', 'name', 'category']);

        return response()->json(['accounts' => $accounts]);
    }
}
