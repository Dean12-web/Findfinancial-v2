<?php

namespace App\Http\Controllers\Purchase;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Http\Requests\StorePurchaseRequest;
use App\Http\Requests\UpdatePurchaseRequest;
use App\Models\Accounting\Bank;
use App\Models\Catalog\Tag;
use App\Models\Organization\Warehouse;
use App\Models\Setting\FormatTransaction;
use App\Models\Transaction\ViewStoreOrder;
use App\Services\PurchaseService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class PurchaseController extends Controller
{
    public function __construct(
        private readonly PurchaseService $purchaseService
    ) {
    }
    public function index(Request $request): Response
    {
        $user = $request->user();

        $allowedColumns = [
            'created_date' => 'view_store_order.created_date',
            'transaction_date' => 'view_store_order.transaction_date',
            'order_id' => 'view_store_order.order_id',
            'billing_due_date' => 'view_store_order.billing_due_date',
            'status' => 'view_store_order.status',
            'total_amount' => 'view_store_order.total_amount',
        ];

        $sortColumn = $allowedColumns[$request->input('sort_column')] ?? 'view_store_order.created_date';
        $sortDirection = strtolower((string) $request->input('sort_direction')) === 'asc' ? 'asc' : 'desc';

        $purchases = ViewStoreOrder::query()
            ->buyerFilter($user)
            ->with(['supplier:id,name', 'store:id,store_name'])
            ->filterStatus($request->input('status'))
            ->when($request->input('start_date'), fn($q, $d) => $q->whereDate('view_store_order.transaction_date', '>=', $d))
            ->when($request->input('end_date'), fn($q, $d) => $q->whereDate('view_store_order.transaction_date', '<=', $d))
            ->when($request->input('keyword'), function ($q, $kw) {
                $q->where(function ($sub) use ($kw) {
                    $sub->where('view_store_order.order_id', 'like', "%{$kw}%")
                        ->orWhere('view_store_order.tags', 'like', "%{$kw}%")
                        ->orWhereHas('supplier', fn($s) => $s->where('name', 'like', "%{$kw}%"));
                });
            })
            ->orderBy($sortColumn, $sortDirection)
            ->paginate($request->input('per_page', 10))
            ->withQueryString();

        return Inertia::render('Purchase/Purchase', [
            'purchases' => $purchases,
            'filters' => [
                'keyword' => $request->input('keyword', ''),
                'status' => $request->input('status', ''),
                'start_date' => $request->input('start_date', ''),
                'end_date' => $request->input('end_date', ''),
                'sort_column' => $request->input('sort_column', 'created_date'),
                'sort_direction' => $sortDirection,
                'per_page' => (int) $request->input('per_page', 10),
            ],
            'metrics' => Inertia::defer(fn() => $this->getPurchaseMetrics($user)),
        ]);
    }

    protected function getPurchaseMetrics($user): array
    {
        $summary = ViewStoreOrder::query()
            ->buyerFilter($user)
            ->selectRaw("
                SUM(CASE WHEN status = 'OPEN' THEN (total_amount - paid) ELSE 0 END) as open_amount,
                SUM(CASE WHEN status = 'OPEN' THEN 1 ELSE 0 END) as open_count,
                SUM(CASE WHEN status = 'OVERDUE' THEN (total_amount - paid) ELSE 0 END) as overdue_amount,
                SUM(CASE WHEN status = 'OVERDUE' THEN 1 ELSE 0 END) as overdue_count,
                SUM(CASE WHEN status = 'PAID' THEN paid ELSE 0 END) as paid_amount,
                SUM(CASE WHEN status = 'PAID' THEN 1 ELSE 0 END) as paid_count
            ")
            ->first();

        return [
            'open' => ['amount' => (float) ($summary->open_amount ?? 0), 'count' => (int) ($summary->open_count ?? 0)],
            'overdue' => ['amount' => (float) ($summary->overdue_amount ?? 0), 'count' => (int) ($summary->overdue_count ?? 0)],
            'paid' => ['amount' => (float) ($summary->paid_amount ?? 0), 'count' => (int) ($summary->paid_count ?? 0)],
        ];
    }

    public function show(Request $request, string $order_id): Response
    {
        $user = $request->user();
        $purchase = ViewStoreOrder::query()
            ->buyerFilter($user)
            ->where('order_id', $order_id)
            ->with(['details.product', 'payments.bank', 'supplier', 'store', 'warehouse'])
            ->firstOrFail();

        return Inertia::render('Purchase/ShowPurchase', [
            'purchase' => $purchase,
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();
        $userProjectId = (int) ($user->project_id ?: ($user->store?->project_id ?? 0));
        $today = now('Asia/Jakarta')->toDateString();

        $tags = Tag::query()
            ->where('project_id', $userProjectId)
            ->get(['category', 'tag'])
            ->map(fn($t) => strtolower("{$t->category}-{$t->tag}"))
            ->values();

        return Inertia::render('Purchase/CreatePurchase', [
            'warehouses' => Warehouse::where('project_id', $userProjectId)->select(['id', 'name'])->get(),
            'banks' => Bank::activeAccounts()->where('project_id', $userProjectId)->select(['id', 'name', 'balance'])->get(),
            'formatTransactions' => FormatTransaction::where('project_id', $userProjectId)->where('status', 1)->select(['id', 'param_1', 'param_2', 'start'])->get(),
            'tags' => $tags,
            'defaultDates' => [
                'billing_date' => $today,
                'billing_due_date' => $today,
            ],
        ]);
    }

    public function store(StorePurchaseRequest $request): RedirectResponse
    {
        $orderId = $this->purchaseService->createPurchase($request->validated(), $request->user());

        return redirect()->route('purchase.show', $orderId)->with('success', 'Transaksi pembelian berhasil dilakukan.');
    }

    public function edit(Request $request, string $order_id): Response
    {
        $user = $request->user();
        $userProjectId = (int) ($user->project_id ?: ($user->store?->project_id ?? 0));

        $purchase = ViewStoreOrder::query()
            ->buyerFilter($user)
            ->where('order_id', $order_id)
            ->with(['details.product', 'supplier'])
            ->firstOrFail();

        $tags = Tag::query()
            ->where('project_id', $userProjectId)
            ->get(['category', 'tag'])
            ->map(fn($t) => strtolower("{$t->category}-{$t->tag}"))
            ->values();

        return Inertia::render('Purchase/CreatePurchase', [
            'purchase' => $purchase,
            'warehouses' => Warehouse::where('project_id', $userProjectId)->select(['id', 'name'])->get(),
            'banks' => Bank::activeAccounts()->where('project_id', $userProjectId)->select(['id', 'name', 'balance'])->get(),
            'formatTransactions' => FormatTransaction::where('project_id', $userProjectId)->where('status', 1)->select(['id', 'param_1', 'param_2', 'start'])->get(),
            'tags' => $tags,
        ]);
    }

    public function update(UpdatePurchaseRequest $request, string $order_id): RedirectResponse
    {
        $this->purchaseService->updatePurchase($order_id, $request->validated(), $request->user());

        return redirect()->route('purchase.show', $order_id)
            ->with('success', 'Data pembelian berhasil diperbarui.');
    }

    public function destroy(Request $request, string $order_id): RedirectResponse
    {
        $this->purchaseService->deletePurchase($order_id, $request->user());

        return redirect()->route('purchase')
            ->with('success', 'Data pembelian berhasil dihapus.');
    }

}
