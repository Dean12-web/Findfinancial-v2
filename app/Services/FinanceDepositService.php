<?php

namespace App\Services;

use App\Models\Accounting\Bank;
use App\Models\Accounting\CashTransaction;
use App\Models\Contact\DepositTransaction;
use App\Models\Organization\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FinanceDepositService
{
    public function __construct(
        private readonly TransactionNumberService $numberService,
        private readonly BalanceService $balanceService,
    ) {
    }

    public function saveDeposit(array $payload, User $user): void
    {
        $userProjectId = (int) ($user->project_id ?: ($user->store?->project_id ?? 0));
        $userId = (int) $payload['user_id'];
        $userType = strtolower((string) $payload['user_type']);
        $formatTrxId = !empty($payload['format_transaction_id']) ? (int) $payload['format_transaction_id'] : null;
        $billingDate = $payload['billing_date'];
        $memo = $payload['memo'] ?? null;
        $tags = $payload['tags'] ?? null;
        $transactions = $payload['items'];
        $updatedBy = Str::limit((string) ($user->username ?? 'system'), 50, '');

        DB::transaction(function () use ($userProjectId, $userId, $userType, $formatTrxId, $billingDate, $memo, $tags, $transactions, $updatedBy) {
            $userTable = $userType === 'supplier' ? 'tb_contact' : 'tb_customer';

            foreach ($transactions as $item) {
                $amount = (int) ($item['amount'] ?? 0);
                if ($amount <= 0) {
                    continue;
                }

                $bank = Bank::query()->activeAccounts()->lockForUpdate()->find((int) $item['bank_id']);
                if (!$bank) {
                    throw ValidationException::withMessages(['items' => 'Akun bank tujuan tidak ditemukan.']);
                }

                $targetUser = DB::table($userTable)->where('id', $userId)->lockForUpdate()->first();
                if (!$targetUser) {
                    throw ValidationException::withMessages(['user_id' => 'Data pengguna deposit tidak ditemukan.']);
                }

                $orderId = $this->numberService->generateOrderNumber($formatTrxId, $userProjectId, 'tb_deposit_transaction');

                DepositTransaction::create([
                    'order_id' => $orderId,
                    'project_id' => $userProjectId,
                    'debit' => 0,
                    'credit' => $amount,
                    'balance' => (int) ($targetUser->deposit ?? 0) + $amount,
                    'description' => "Deposit Saldo seesar {$amount} No. Transasksi {$orderId}",
                    'id_bank' => $bank->id,
                    'date' => $billingDate,
                    'memo' => $memo,
                    'tags' => $tags,
                    'role_user' => $userType,
                    'id_user' => $userId,
                    'updated_by' => $updatedBy,
                ]);

                CashTransaction::create([
                    'order_id' => $orderId,
                    'code' => 'Deposit',
                    'debit' => 0,
                    'credit' => $amount,
                    'balance' => (int) $bank->balance + $amount,
                    'title' => Str::limit("Deposit Saldo ke {$bank->name}, No. Transaksi {$orderId}", 100, ''),
                    'id_bank' => $bank->id,
                    'date' => $billingDate,
                    'memo' => Str::limit((string) ($memo ?? ''), 50, ''),
                    'updated_by' => Str::limit($updatedBy, 10, ''),
                ]);

                $this->balanceService->syncBankBalance($bank->id);
                if ($userType === 'supplier') {
                    $this->balanceService->syncSupplierDeposit($userId);
                } else {
                    $this->balanceService->syncCustomerDeposit($userId);
                }
            }
        });

    }
}