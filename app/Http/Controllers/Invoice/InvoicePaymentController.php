<?php

namespace App\Http\Controllers\Invoice;

use App\Http\Controllers\Controller;
use App\Models\Transaction\StoreOrder;
use App\Models\Transaction\StoreOrderPayment;
use App\Services\BalanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InvoicePaymentController extends Controller
{
    public function destroy(Request $request, int $id, BalanceService $balanceService): RedirectResponse
    {
        $user = $request->user();

        // 1. Otorisasi
        if (!$user->isSuperadmin() && (!$user->limitationAccess || !$user->limitationAccess->canAccess('delete_approve_payment'))) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus pembayaran ini.');
        }

        // 2. Ambil data payment beserta order untuk validasi hak akses toko/proyek
        $payment = StoreOrderPayment::with('order')->findOrFail($id);

        if ($payment->order) {
            if (in_array($user->role_user, ['adminbranch', 'cashier'], true)) {
                abort_unless((int) $payment->order->store_id === (int) $user->store_id, 403);
            } elseif (!$user->isSuperadmin()) {
                abort_unless((int) $payment->order->project_id === (int) ($user->project_id ?: ($user->store?->project_id ?? 0)), 403);
            }
        }

        // 3. Eksekusi penghapusan, sinkronisasi kas/deposit, & perbarui status faktur
        DB::transaction(function () use ($payment, $balanceService) {
            $bankId = (int) ($payment->id_bank_destination ?: $payment->id_bank);
            $storeOrderId = (string) $payment->store_order_id;
            $amount = (int) $payment->amount;
            $order = StoreOrder::query()->where('order_id', $storeOrderId)->lockForUpdate()->first();

            $payment->delete();

            if ($bankId > 0) {
                DB::table('tb_cash_transaction')
                    ->where('order_id', $storeOrderId)
                    ->where('id_bank', $bankId)
                    ->where('credit', $amount)
                    ->limit(1)
                    ->delete();

                $balanceService->syncBankBalance($bankId);
            } elseif ($order && (int) $order->customer_id > 0) {
                DB::table('tb_deposit_transaction')
                    ->where('order_id', $storeOrderId)
                    ->where('id_user', (int) $order->customer_id)
                    ->where('debit', $amount)
                    ->limit(1)
                    ->delete();

                $balanceService->syncCustomerDeposit((int) $order->customer_id);
            }

            if ($order) {
                $remainingPaid = (int) StoreOrderPayment::query()
                    ->where('store_order_id', $storeOrderId)
                    ->where('status', 'approved')
                    ->sum('amount');

                if ($remainingPaid < (int) $order->total_amount) {
                    $today = now('Asia/Jakarta')->toDateString();
                    $dueDate = $order->billing_due_date ? $order->billing_due_date->toDateString() : null;
                    $newStatus = ($dueDate && $dueDate < $today) ? 'OVERDUE' : 'OPEN';
                    $order->update(['status' => $newStatus]);
                }
            }
        });

        return back()->with('success', 'Riwayat pembayaran berhasil dihapus.');
    }
}

