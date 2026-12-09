<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListExpenseRequest;
use App\Http\Requests\StoreExpenseRequest;
use App\Models\Accounting\Bank;
use App\Models\Catalog\Tag;
use App\Models\Contact\Contact;
use App\Models\Setting\FormatTransaction;
use App\Services\ExpenseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseController extends Controller
{
    public function __construct(
        private readonly ExpenseService $expenseService
    ) {
    }

    public function index(ListExpenseRequest $request): Response
    {
        $user = $request->user();
        $userProjectId = (int) ($user->project_id ?: ($user->store?->project_id ?? 0));
        $filters = $request->validated();

        $allowedColumns = [
            'created_date' => 'created_date',
            'transaction_date' => 'transaction_date',
            'order_id' => 'order_id',
            'total_amount' => 'total_amount',
        ];
        $sortColumn = $allowedColumns[$filters['sort_column'] ?? 'created_date'] ?? 'created_date';
        $sortDirection = ($filters['sort_direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $query = DB::table('view_expenses')
            ->when(
                $user->isAdminBranch(),
                fn($q) => $q->where('store_id', $user->store_id),
                fn($q) => $q->where('project_id', $userProjectId)
            )
            ->when($filters['start_date'] ?? null, fn($q, $d) => $q->whereDate('transaction_date', '>=', $d))
            ->when($filters['end_date'] ?? null, fn($q, $d) => $q->whereDate('transaction_date', '<=', $d))
            ->when($filters['keyword'] ?? null, function ($q, $kw) {
                $q->where(function ($sub) use ($kw) {
                    $sub->where('order_id', 'like', "%{$kw}%")
                        ->orWhere('contact_name', 'like', "%{$kw}%")
                        ->orWhere('bank_name', 'like', "%{$kw}%")
                        ->orWhere('tags', 'like', "%{$kw}%");
                });
            })
            ->orderBy($sortColumn, $sortDirection);

        return Inertia::render('Expense/Expense', [
            'expenses' => $query->paginate((int) ($filters['per_page'] ?? 15))->withQueryString(),
            'filters' => [
                'keyword' => $filters['keyword'] ?? '',
                'start_date' => $filters['start_date'] ?? '',
                'end_date' => $filters['end_date'] ?? '',
                'sort_column' => $filters['sort_column'] ?? 'created_date',
                'sort_direction' => $sortDirection,
                'per_page' => (int) ($filters['per_page'] ?? 15),
            ],
        ]);
    }

    public function show(Request $request, string $order_id): Response
    {
        $user = $request->user();
        $userProjectId = (int) ($user->project_id ?: ($user->store?->project_id ?? 0));

        $expense = DB::table('view_expenses')
            ->where('order_id', $order_id)
            ->when(
                $user->isAdminBranch(),
                fn($q) => $q->where('store_id', $user->store_id),
                fn($q) => $q->where('project_id', $userProjectId)
            )
            ->first();

        abort_if(!$expense, 404, 'Data pengeluaran tidak ditemukan.');

        $details = DB::table('view_expenses_detail')
            ->where('order_id', $order_id)
            ->get();

        return Inertia::render('Expense/ShowExpense', [
            'expense' => $expense,
            'details' => $details,
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();
        $userProjectId = (int) ($user->project_id ?: ($user->store?->project_id ?? 0));

        $banks = Bank::query()
            ->activeAccounts()
            ->when(
                $user->store_id !== null && (int) $user->store_id > 0,
                fn($q) => $q->where('store_id', (int) $user->store_id),
                fn($q) => $q->where('project_id', $userProjectId)
            )
            ->select(['id', 'name', 'balance'])
            ->orderBy('name')
            ->get();

        $costAccounts = Bank::query()
            ->whereNotIn('category', ['Kas & Bank', 'Kartu Kredit', 'kartu Kredit'])
            ->when(
                $user->store_id !== null && (int) $user->store_id > 0,
                fn($q) => $q->where('store_id', (int) $user->store_id),
                fn($q) => $q->where('project_id', $userProjectId)
            )
            ->select(['id', 'name', 'category'])
            ->orderBy('name')
            ->get();

        $contacts = Contact::query()
            ->when(
                $user->isAdminBranch(),
                fn($q) => $q->where('store_id', $user->store_id),
                fn($q) => $q->where('project_id', $userProjectId)
            )
            ->select(['id', 'name', 'role_user'])
            ->orderBy('role_user')
            ->orderBy('name')
            ->get()
            ->groupBy('role_user');

        $formatTransactions = FormatTransaction::query()
            ->where('project_id', $userProjectId)
            ->where('status', 1)
            ->select(['id', 'param_1', 'param_2', 'start'])
            ->get();

        $tags = Tag::query()
            ->where('project_id', $userProjectId)
            ->get(['category', 'tag'])
            ->map(fn($t) => strtolower("{$t->category}-{$t->tag}"))
            ->values();

        return Inertia::render('Expense/CreateExpense', [
            'banks' => $banks,
            'costAccounts' => $costAccounts,
            'contacts' => $contacts,
            'formatTransactions' => $formatTransactions,
            'tags' => $tags,
            'defaultDate' => now('Asia/Jakarta')->toDateString(),
        ]);
    }

    public function store(StoreExpenseRequest $request): RedirectResponse
    {
        $orderId = $this->expenseService->createExpense($request->validated(), $request->user());

        return redirect()
            ->route('expenses.show', $orderId)
            ->with('success', "Pengeluaran {$orderId} berhasil dicatat.");
    }

    public function destroy(Request $request, string $order_id): RedirectResponse
    {
        $this->expenseService->deleteExpense($order_id, $request->user());

        return redirect()
            ->route('expenses')
            ->with('success', "Pengeluaran {$order_id} berhasil dihapus.");
    }
}