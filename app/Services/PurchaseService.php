<?php

namespace App\Services;

use App\Models\Accounting\Bank;
use App\Models\Accounting\CashTransaction;
use App\Models\Catalog\Product;
use App\Models\Catalog\ProductStock;
use App\Models\Organization\User;
use App\Models\Transaction\StoreOrder;
use App\Models\Transaction\StoreOrderDetail;
use App\Models\Transaction\StoreOrderPayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PurchaseService
{
    public function __construct(
        private readonly StockService $stockService,
        private readonly TransactionNumberService $numberService,
        private readonly BalanceService $balanceService
    ) {
    }

    public function createPurchase(array $data, User $user): string
    {
        return DB::transaction(function () use ($data, $user) {
            $userProjectId = (int) ($user->project_id ?: ($user->store?->project_id ?? 0));
            $updatedBy = Str::limit((string) ($user->username ?? 'system'), 50, '');
            $formatTrxId = !empty($data['format_transaction_id']) ? (int) $data['format_transaction_id'] : null;

            $orderId = $this->numberService->generateOrderNumber($formatTrxId, $userProjectId, 'tb_store_order');
            if (!$orderId) {
                $orderId = 'PO-' . now('Asia/Jakarta')->format('YmdHis');
            }

            $calc = $this->recalculateOrder($data);

            $bank = Bank::query()
                ->activeAccounts()
                ->when(
                    $user->store_id !== null && (int) $user->store_id > 0,
                    fn($q) => $q->where('store_id', (int) $user->store_id),
                    fn($q) => $q->where('project_id', $userProjectId)
                )
                ->lockForUpdate()
                ->find($data['bank_id']);

            if (!$bank) {
                throw ValidationException::withMessages(['bank_id' => 'Tentukan Sumber Dana yang valid.']);
            }

            $paid = min($calc['total_amount'], (int) $data['paid']);
            if ($paid > 0 && (int) $bank->balance < $paid) {
                throw ValidationException::withMessages(['bank_id' => 'Saldo sumber dana tidak mencukupi untuk melakukan pembayaran.']);
            }
            $sisa = max(0, $calc['total_amount'] - $paid);

            StoreOrder::create([
                'project_id' => $userProjectId,
                'role_project' => 'buyer',
                'store_id' => 0,
                'role_store' => '',
                'warehouse_id' => (int) $data['warehouse_id'],
                'supplier_id' => (int) $data['supplier_id'],
                'customer_id' => 0,
                'order_id' => $orderId,
                'amount' => $calc['gross_amount'],
                'discount' => $calc['total_discount'],
                'shipping_cost' => $calc['shipping_cost'],
                'total_amount' => $calc['total_amount'],
                'poin' => 0,
                'billing_address' => $data['billing_address'] ?? '',
                'invoice_date' => $data['billing_date'],
                'billing_due_date' => $data['billing_due_date'],
                'shipping_address' => $data['shipping_address'] ?? '',
                'shipping_date' => $data['shipping_date'] ?? null,
                'shipping_option' => $data['shipping_option'] ?? '',
                'tags' => $data['tags'] ?? '',
                'notes' => $data['notes'] ?? '',
                'memo' => $data['memo'] ?? '',
                'transaction_date' => $data['billing_date'],
                'status' => $sisa > 0 ? 'OPEN' : 'PAID',
            ]);

            foreach ($calc['items'] as $item) {
                StoreOrderDetail::create([
                    'store_order_id' => $orderId,
                    'product_id' => $item['product_id'],
                    'price' => $item['price_buy'],
                    'price_buy' => $item['price_buy'],
                    'quantity' => $item['quantity'],
                    'discount' => $item['discount_input'],
                    'total' => $item['line_total'],
                ]);

                $this->stockService->creditStock(
                    orderId: $orderId,
                    productId: $item['product_id'],
                    warehouseId: (int) $data['warehouse_id'],
                    storeId: 0,
                    qty: $item['quantity'],
                    date: $data['billing_date'],
                    state: 'purchase',
                    updatedBy: $updatedBy
                );

                Product::where('id', $item['product_id'])->update(['price_buy' => $item['price_buy']]);
            }

            if ($paid > 0) {
                $paymentNo = $this->numberService->generateOrderNumber(null, $userProjectId, 'tb_store_order_payment');
                $notes = $sisa > 0 ? 'Uang Muka' : 'Dibayar Lunas';

                StoreOrderPayment::create([
                    'store_order_id' => $orderId,
                    'order_id' => $paymentNo,
                    'amount' => $paid,
                    'sisa' => $sisa,
                    'notes' => Str::limit($notes, 30, ''),
                    'id_bank' => $bank->id,
                    'id_bank_destination' => 0,
                    'status' => 'approved',
                    'date' => $data['billing_date'],
                    'updated_by' => $updatedBy,
                ]);

                CashTransaction::create([
                    'order_id' => $orderId,
                    'code' => 'Purchase',
                    'debit' => $paid,
                    'credit' => 0,
                    'balance' => (int) $bank->balance - $paid,
                    'title' => Str::limit("{$notes}, No. Transaksi {$orderId}", 100, ''),
                    'memo' => Str::limit((string) ($data['memo'] ?? ''), 50, ''),
                    'id_bank' => $bank->id,
                    'date' => $data['billing_date'],
                    'updated_by' => Str::limit($updatedBy, 10, ''),
                ]);

                $this->balanceService->syncBankBalance($bank->id);
            }

            return $orderId;
        });
    }

    public function updatePurchase(string $orderId, array $data, User $user): void
    {
        DB::transaction(function () use ($orderId, $data, $user) {
            $userProjectId = (int) ($user->project_id ?: ($user->store?->project_id ?? 0));
            $updatedBy = Str::limit((string) ($user->username ?? 'system'), 50, '');

            $order = StoreOrder::query()
                ->where('order_id', $orderId)
                ->where('project_id', $userProjectId)
                ->where('role_project', 'buyer')
                ->lockForUpdate()
                ->first();

            if (!$order) {
                throw ValidationException::withMessages(['order_id' => 'Data pembelian tidak ditemukan.']);
            }

            $alreadyPaid = (int) StoreOrderPayment::query()
                ->where('store_order_id', $orderId)
                ->where('status', 'approved')
                ->sum('amount');

            $calc = $this->recalculateOrder($data);
            if ($calc['total_amount'] < $alreadyPaid) {
                throw ValidationException::withMessages([
                    'items' => 'Total tagihan baru tidak boleh lebih kecil dari pembayaran yang sudah tercatat.',
                ]);
            }

            $sisa = max(0, $calc['total_amount'] - $alreadyPaid);

            $oldDetails = StoreOrderDetail::where('store_order_id', $orderId)->get();
            ProductStock::where('order_id', $orderId)->delete();
            foreach ($oldDetails as $old) {
                $this->stockService->adjustStock($order->transaction_date?->format('Y-m-d') ?? $data['billing_date'], (int) $old->product_id, (int) $order->warehouse_id);
            }
            StoreOrderDetail::where('store_order_id', $orderId)->delete();

            $order->update([
                'warehouse_id' => (int) $data['warehouse_id'],
                'supplier_id' => (int) $data['supplier_id'],
                'amount' => $calc['gross_amount'],
                'discount' => $calc['total_discount'],
                'shipping_cost' => $calc['shipping_cost'],
                'total_amount' => $calc['total_amount'],
                'billing_address' => $data['billing_address'] ?? '',
                'invoice_date' => $data['billing_date'],
                'billing_due_date' => $data['billing_due_date'],
                'shipping_address' => $data['shipping_address'] ?? '',
                'shipping_date' => $data['shipping_date'] ?? null,
                'shipping_option' => $data['shipping_option'] ?? '',
                'tags' => $data['tags'] ?? '',
                'notes' => $data['notes'] ?? '',
                'memo' => $data['memo'] ?? '',
                'transaction_date' => $data['billing_date'],
                'status' => $sisa > 0 ? 'OPEN' : 'PAID',
            ]);

            foreach ($calc['items'] as $item) {
                StoreOrderDetail::create([
                    'store_order_id' => $orderId,
                    'product_id' => $item['product_id'],
                    'price' => $item['price_buy'],
                    'price_buy' => $item['price_buy'],
                    'quantity' => $item['quantity'],
                    'discount' => $item['discount_input'],
                    'total' => $item['line_total'],
                ]);

                $this->stockService->creditStock(
                    orderId: $orderId,
                    productId: $item['product_id'],
                    warehouseId: (int) $data['warehouse_id'],
                    storeId: 0,
                    qty: $item['quantity'],
                    date: $data['billing_date'],
                    state: 'purchase',
                    updatedBy: $updatedBy
                );
            }
        });
    }

    public function deletePurchase(string $orderId, User $user): void
    {
        DB::transaction(function () use ($orderId, $user) {
            $userProjectId = (int) ($user->project_id ?: ($user->store?->project_id ?? 0));

            $order = StoreOrder::query()
                ->where('order_id', $orderId)
                ->where('project_id', $userProjectId)
                ->where('role_project', 'buyer')
                ->lockForUpdate()
                ->first();

            if (!$order) {
                throw ValidationException::withMessages(['order_id' => 'Data pembelian tidak ditemukan.']);
            }

            $bankIds = CashTransaction::where('order_id', $orderId)->pluck('id_bank')->unique();
            $details = StoreOrderDetail::where('store_order_id', $orderId)->get();

            CashTransaction::where('order_id', $orderId)->delete();
            ProductStock::where('order_id', $orderId)->delete();
            StoreOrderPayment::where('store_order_id', $orderId)->delete();
            StoreOrderDetail::where('store_order_id', $orderId)->delete();
            $order->delete();

            $trxDate = $order->transaction_date?->format('Y-m-d') ?? now('Asia/Jakarta')->toDateString();
            foreach ($details as $detail) {
                $this->stockService->adjustStock($trxDate, (int) $detail->product_id, (int) $order->warehouse_id);
            }
            foreach ($bankIds as $bankId) {
                if ((int) $bankId > 0) {
                    $this->balanceService->syncBankBalance((int) $bankId);
                }
            }
        });
    }

    private function recalculateOrder(array $data): array
    {
        $grossAmount = 0;
        $lineDiscountSum = 0;
        $netItemsSum = 0;
        $normalizedItems = [];

        foreach ($data['items'] as $row) {
            $qty = (float) $row['quantity'];
            $price = (int) $row['price_buy'];
            $lineGross = (int) round($price * $qty);
            $discType = $row['discount_type'] ?? 'percentage';
            $discVal = (float) ($row['discount'] ?? 0);

            $lineDiscount = $discType === 'percentage'
                ? (int) round($lineGross * min(100, max(0, $discVal)) / 100)
                : (int) min($lineGross, max(0, round($discVal)));

            $lineTotal = max(0, $lineGross - $lineDiscount);

            $grossAmount += $lineGross;
            $lineDiscountSum += $lineDiscount;
            $netItemsSum += $lineTotal;

            $normalizedItems[] = [
                'product_id' => (int) $row['product_id'],
                'quantity' => $qty,
                'price_buy' => $price,
                'discount_input' => (int) round($discVal),
                'line_total' => $lineTotal,
            ];
        }

        $masterDiscount = $data['discount_type'] === 'percentage'
            ? (int) round($netItemsSum * min(100, max(0, (int) $data['discount_value'])) / 100)
            : (int) min($netItemsSum, max(0, (int) $data['discount_value']));

        $totalDiscount = $lineDiscountSum + $masterDiscount;
        $shippingCost = (int) ($data['shipping_cost'] ?? 0);
        $totalAmount = max(0, $grossAmount + $shippingCost - $totalDiscount);

        return [
            'gross_amount' => $grossAmount,
            'total_discount' => $totalDiscount,
            'shipping_cost' => $shippingCost,
            'total_amount' => $totalAmount,
            'items' => $normalizedItems,
        ];
    }
}