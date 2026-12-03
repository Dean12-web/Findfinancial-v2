<?php

namespace App\Http\Controllers\Purchase;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePurchasePaymentRequest;
use App\Models\Accounting\Bank;
use App\Models\Setting\FormatTransaction;
use App\Models\Transaction\ViewStoreOrder;
use App\Services\PurchasePaymentService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
;

class PurchasePaymentController extends Controller
{
    public function __construct(
        private readonly PurchasePaymentService $paymentService
    ) {
    }

    public function create(Request $request): Response
    {
        $user = $request->user();
        $noTransaction = (string) $request->query('no_transaction', '');
        $userProjectId = (int) ($user->project_id ?: ($user->store?->project_id ?? 0));

        $purchase = ViewStoreOrder::query()
            ->buyerFilter($user)
            ->with(['supplier:id,name', 'store:id,store_name'])
            ->where('order_id', $noTransaction)
            ->firstOrFail();

        $banks = Bank::query()
            ->activeAccounts()
            ->when(
                $user->store_id !== null && $user->store_id > 0,
                fn($q) => $q->where('store_id', $user->store_id),
                fn($q) => $q->where('project_id', $userProjectId),
            )
            ->select(['id', 'name', 'balance'])
            ->get();

        $formatTransactions = FormatTransaction::query()
            ->where('project_id', $userProjectId)
            ->where('status', 1)
            ->select(['id', 'param_1', 'param_2', 'start'])
            ->get();

        return Inertia::render('Purchase/MakePayment', [
            'purchase' => [
                'order_id' => $purchase->order_id,
                'supplier_name' => $purchase->supplier?->name ?? $purchase->store?->store_name ?? '-',
                'billing_due_date' => $purchase->billing_due_date?->format('Y-m-d'),
                'transaction_date' => $purchase->transaction_date?->format('Y-m-d'),
                'total_amount' => (int) $purchase->total_amount,
                'paid' => (float) $purchase->paid,
                'tags' => $purchase->tags,
                'status' => $purchase->status
            ],
            'banks' => $banks,
            'formatTransactions' => $formatTransactions
        ]);
    }

    public function store(StorePurchasePaymentRequest $request): \Illuminate\Http\RedirectResponse
    {
        $validated = $request->validated();
        $result = $this->paymentService->recordPayment($validated['order_id'], $validated, $request->user());

        return redirect()->route('purchase.show', $validated['order_id'])->with('success', $result['is_paid'] ? "Pembelian {$validated['order_id']} berhasil dilunasi" : 'Pembayaran pembelian berhasil dicatat.');
    }

}
