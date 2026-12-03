<?php

namespace App\Http\Controllers\Purchase;

use App\Http\Controllers\Controller;
use App\Jobs\SendPurchasePdfMailJob;
use App\Models\Transaction\ViewStoreOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PurchasePrintController extends Controller
{
    public function print(Request $request, string $order_id): Response
    {
        $purchase = $this->loadPurchase($request, $order_id, [
            'details.product',
            'payments.bank',
            'supplier',
            'store',
        ]);

        return Inertia::render('Purchase/PrintPurchase', [
            'purchase' => $purchase,
        ]);
    }

    public function deliveryNote(Request $request, string $order_id): Response
    {
        $purchase = $this->loadPurchase($request, $order_id, [
            'details.product',
            'supplier',
            'store',
            'warehouse',
        ]);

        return Inertia::render('Purchase/DeliveryNote', [
            'purchase' => $purchase,
        ]);
    }

    public function sendEmail(Request $request, string $order_id): RedirectResponse
    {
        $order = $this->loadPurchase($request, $order_id, [
            'details.product',
            'supplier',
            'store',
        ]);
        $email = $order->supplier?->email ?? null;

        if (empty($email)) {
            return back()->with('error', 'Email supplier tidak tersedia.');
        }

        $userProjectId = (int) ($request->user()->project_id ?: ($request->user()->store?->project_id ?? 0));
        SendPurchasePdfMailJob::dispatch($order_id, $email, $userProjectId);

        return back()->with('success', "Faktur pembelian sedang dikirim ke {$email}.");
    }

    private function loadPurchase(Request $request, string $orderId, array $relations): ViewStoreOrder
    {
        return ViewStoreOrder::query()
            ->buyerFilter($request->user())
            ->with($relations)
            ->where('order_id', $orderId)
            ->firstOrFail();
    }
}
