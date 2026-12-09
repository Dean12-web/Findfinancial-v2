<?php
namespace App\Services;

use App\Models\Accounting\Bank;
use App\Models\Accounting\CashTransaction;
use App\Models\Organization\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ExpenseService
{
    public function __construct(
        private readonly TransactionNumberService $numberService,
        private readonly BalanceService $balanceService,
    ) {
    }

    public function createExpense(array $data, User $user): string
    {
        $today = now('Asia/Jakarta')->toDateString();
        $canBypassDate = (bool) ($user->can_bypass_date || $user->canAccess('bypass_date'));

        if ($data['billing_date'] < $today && !$canBypassDate) {
            throw ValidationException::withMessages([
                'billing_date' => 'Tanggal transaksi tidak sama dengan tanggal hari ini, mohon hubungi spv cabang terkait.'
            ]);
        }

        return DB::transaction(function () use ($data, $user) {
            $userProjectId = (int) ($user->project_id ?: ($user->store?->project_id ?? 0));
            $updateBy = Str::limit((string) ($user->username ?? 'system'), 50, '');
            $formatTrxId = !empty($data['format_transaction_id']) ? (int) $data['format_transaction_id'] : null;

            $totalAmount = (int) collect($data['items'])->sum('amount');

            $bank = Bank::query()
                ->activeAccounts()
                ->lockForUpdate()
                ->find((int) $data['bank_id']);

            if (!$bank || (int) $bank->balance < $totalAmount) {
                throw ValidationException::withMessages([
                    'bank_id' => 'Pastikan saldo sumber dana cukup untuk melakukan pembayaran.',
                ]);
            }

            $orderId = $this->numberService->generateOrderNumber($formatTrxId, $userProjectId, 'tb_expenses');

            DB::table('tb_expenses')->insert([
                'contact_id' => (int) $data['contact_id'],
                'project_id' => $userProjectId,
                'store_id' => !empty($user->store_id) ? (int) $user->store_id : (int) ($bank->store_id ?? 0),
                'id_bank' => (int) $bank->id,
                'order_id' => $orderId,
                'total_amount' => $totalAmount,
                'tags' => $data['tags'] ?? '',
                'memo' => $data['memo'] ?? '',
                'transaction_date' => $data['billing_date'],
                'status' => 'PAID',
                'updated_by' => $updateBy,
            ]);

            foreach ($data['items'] as $item) {
                DB::table('tb_expenses_detail')->insert([
                    'cost_account' => (int) $item['cost_account_id'],
                    'order_id' => $orderId,
                    'amount' => (int) $item['amount'],
                    'description' => $item['description'] ?? null,
                    'updated_by' => $updateBy,
                ]);
            }

            CashTransaction::create([
                'order_id' => $orderId,
                'code' => 'Expenses',
                'debit' => $totalAmount,
                'credit' => 0,
                'balance' => (int) $bank->balance - $totalAmount,
                'title' => Str::limit("Biaya Pengeluaran dari {$bank->name}, No. Transaksi {$orderId}", 100, ''),
                'memo' => Str::limit((string) ($data['memo'] ?? ''), 50, ''),
                'id_bank' => (int) $bank->id,
                'date' => $data['billing_date'],
                'updated_by' => Str::limit($updateBy, 10, ''),
            ]);

            $this->balanceService->syncBankBalance((int) $bank->id);

            return $orderId;
        });
    }

    public function deleteExpense(string $orderId, User $user): void
    {
        DB::transaction(function () use ($orderId, $user) {
            $userProjectId = (int) ($user->project_id ?: ($user->store?->project_id ?? 0));

            $query = DB::table('tb_expenses')->where('order_id', $orderId)->lockForUpdate();

            if ($user->isAdminBranch()) {
                $query->where('store_id', $user->store_id);
            } else {
                $query->where('project_id', $userProjectId);
            }

            $expense = $query->first();
            if (!$expense) {
                throw ValidationException::withMessages([
                    'order_id' => 'Data pengeluaran tidak ditemukan atau Anda tidak memiliki akses.',
                ]);
            }

            $bankId = (int) $expense->id_bank;

            CashTransaction::where('order_id', $orderId)->delete();
            DB::table('tb_expenses_detail')->where('order_id', $orderId)->delete();
            DB::table('tb_expenses')->where('order_id', $orderId)->delete();

            if ($bankId > 0) {
                $this->balanceService->syncBankBalance($bankId);
            }
        });
    }

}