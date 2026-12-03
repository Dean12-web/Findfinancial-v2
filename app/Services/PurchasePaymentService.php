<?php
namespace App\Services;

use App\Models\Accounting\Bank;
use App\Models\Accounting\CashTransaction;
use App\Models\Organization\User;
use App\Models\Transaction\StoreOrder;
use App\Models\Transaction\StoreOrderPayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PurchasePaymentService
{
    public function __construct(
        private readonly TransactionNumberService $numberService,
        private readonly BalanceService $balanceService
    ) {
    }

    public function recordPayment(string $orderId, array $data, User $user): array
    {
        return DB::transaction(function () use ($orderId, $data, $user) {
            $userProjectId = (int) ($user->project_id ?: ($user->store?->project_id ?? 0));
            $updatedBy = Str::limit((string) ($user->username ?? 'system'), 50, '');

            $orderQuery = StoreOrder::query()->where('order_id', $orderId)->lockForUpdate();

            if (in_array($user->role_user, ['adminbranch', 'cashier'], true)) {
                $orderQuery->where('store_id', $user->store_id)->where('role_store', 'buyer');
            } else {
                $orderQuery->where('project_id', $userProjectId)->where('role_project', 'buyer');
            }

            $order = $orderQuery->first();
            if (!$order) {
                throw ValidationException::withMessages(['order_id' => 'Faktur pembelian tidak ditemukan.']);
            }

            $alreadyPaid = (int) StoreOrderPayment::query()
                ->where('store_order_id', $orderId)
                ->where('status', 'approved')
                ->sum('amount');

            $sisaTagihan = (int) $order->total_amount - $alreadyPaid;
            if ($sisaTagihan <= 0 || $order->status === 'PAID') {
                throw ValidationException::withMessages(['paid' => 'Tagihan pembelian ini sudah lunas.']);
            }

            $clearPaid = min($sisaTagihan, (int) $data['paid']);
            $sisaSetelahBayar = max(0, $sisaTagihan - $clearPaid);

            $bank = Bank::query()->activeAccounts()->lockForUpdate()->find((int) $data['bank_id']);
            if (!$bank || (int) $bank->balance < $clearPaid) {
                throw ValidationException::withMessages(['bank_id' => 'Pastikan saldo sumber dana cukup untuk melakukan pembayaran.']);
            }

            $timesPayment = StoreOrderPayment::where('store_order_id', $orderId)->count();
            $isLunas = $sisaSetelahBayar === 0;
            $notes = $isLunas ? 'Dibayar Lunas' : 'Cicilan ke-' . ($timesPayment + 1);
            $isAdminPusat = in_array($user->role_user, ['superadmin', 'admin'], true);

            $formatTrxId = !empty($data['format_transaction_id']) ? (int) $data['format_transaction_id'] : null;
            $paymenyOrderId = $this->numberService->generateOrderNumber($formatTrxId, $userProjectId, 'tb_store_order_payment');

            StoreOrderPayment::create([
                'store_order_id' => $orderId,
                'order_id' => $paymenyOrderId,
                'amount' => $clearPaid,
                'sisa' => $sisaSetelahBayar,
                'notes' => Str::limit($notes, 30, ''),
                'id_bank' => (int) $bank->id,
                'id_bank_destination' => 0,
                'status' => $isAdminPusat ? 'approved' : 'pending',
                'date' => $data['billing_date'],
                'updated_by' => $updatedBy,
            ]);

            if ($isAdminPusat) {
                CashTransaction::create([
                    'order_id' => $orderId,
                    'code' => 'Purchase',
                    'debit' => $clearPaid,
                    'credit' => 0,
                    'balance' => (int) $bank->balance - $clearPaid,
                    'title' => Str::limit("{$notes}, No. Transaksi {$orderId}", 100, ''),
                    'memo' => Str::limit((string) ($data['memo'] ?? ''), 50, ''),
                    'id_bank' => (int) $bank->id,
                    'date' => $data['billing_date'],
                    'updated_by' => Str::limit($updatedBy, 10, ''),
                ]);

                $this->balanceService->syncBankBalance((int) $bank->id);

                if ($isLunas) {
                    $order->update(['status' => 'PAID']);
                }
            }

            return [
                'order_id' => $orderId,
                'paid_amount' => $clearPaid,
                'is_paid' => $isLunas && $isAdminPusat,
            ];
        });
    }
}