<?php

namespace App\Services;

use App\Models\Accounting\Bank;
use App\Models\Accounting\CashTransaction;
use App\Models\Organization\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FinanceBankService
{
    public function __construct(
        private readonly BalanceService $balanceService
    ) {
    }

    public function saveBank(?int $id, array $payload, User $user, bool $allowCustomStore = false): Bank
    {
        $userProjectId = (int) ($user->project_id ?: ($user->store?->project_id ?? 0));
        $storeId = $allowCustomStore ? (int) ($payload['store_id'] ?? 0) : ($user->store_id !== null ? (int) $user->store_id : 0);

        $data = [
            'name' => $payload['name'],
            'sub' => !empty($payload['sub']) ? $payload['sub'] : null,
            'store_id' => $storeId,
            'project_id' => $allowCustomStore ? $userProjectId : ($storeId > 0 ? 0 : $userProjectId),
            'category' => $payload['category'],
            'updated_by' => Str::limit((string) ($user->username ?? 'system'), 50, ''),
        ];

        if (!empty($id)) {
            $bank = Bank::query()->forUserTenant($user)->findOrFail($id);
            $bank->update($data);
            return $bank->fresh();
        }

        return Bank::create($data);
    }

    public function saveQrisImage(Bank $bank, UploadedFile $file): Bank
    {
        $uploadDir = public_path('uploads');
        if (!File::isDirectory($uploadDir)) {
            File::makeDirectory($uploadDir, 0775, true);
        }
        $filename = time() . '_img_qris.' . $file->getClientOriginalExtension();
        $file->move($uploadDir, $filename);

        if (!empty($bank->image_path)) {
            $oldFile = $uploadDir . DIRECTORY_SEPARATOR . basename($bank->image_path);
            if (File::exists($oldFile)) {
                File::delete($oldFile);
            }
        }

        $bank->update([
            'image' => $filename,
            'image_path' => url('uploads/' . $filename),
        ]);

        return $bank->fresh();
    }

    public function transfer(int $fromBankId, int $toBankId, int $amount, string $date, ?string $memo, User $user): void
    {
        if ($fromBankId === $toBankId) {
            throw ValidationException::withMessages([
                'bank_destination_id' => 'Bank sumber dan tujuan tidak boleh sama.',
            ]);
        }

        DB::transaction(function () use ($fromBankId, $toBankId, $amount, $date, $memo, $user) {
            $ids = [$fromBankId, $toBankId];
            sort($ids);
            $banks = Bank::query()->forUserTenant($user)->whereIn('id', $ids)->lockForUpdate()->get()->keyBy('id');

            $bankFrom = $banks->get($fromBankId);
            $bankDestiny = $banks->get($toBankId);

            if (!$bankFrom || !$bankDestiny) {
                throw ValidationException::withMessages([
                    'bank_from_id' => 'Sumber dana atau tujuan dana tidak valid.',
                ]);
            }

            if ((int) $bankFrom->balance < $amount) {
                throw ValidationException::withMessages([
                    'amount' => 'Pastikan saldo sumber dana cukup untuk melakukan transfer.',
                ]);
            }

            $updatedBy = Str::limit((string) ($user->username ?? 'system'), 10, '');
            $safeMemo = Str::limit((string) ($memo ?? ''), 50, '');

            CashTransaction::create([
                'code' => 'Bank Transfer',
                'debit' => $amount,
                'credit' => 0,
                'balance' => (int) $bankFrom->balance - $amount,
                'title' => Str::limit('Kirim Uang ke ' . $bankDestiny->name, 100, ''),
                'id_bank' => $bankFrom->id,
                'date' => $date,
                'memo' => $safeMemo,
                'updated_by' => $updatedBy,
            ]);

            CashTransaction::create([
                'code' => 'Bank Transfer',
                'debit' => 0,
                'credit' => $amount,
                'balance' => (int) $bankDestiny->balance + $amount,
                'title' => Str::limit('Terima Uang dari ' . $bankFrom->name, 100, ''),
                'id_bank' => $bankDestiny->id,
                'date' => $date,
                'memo' => $safeMemo,
                'updated_by' => $updatedBy,
            ]);

            $this->balanceService->syncBankBalance($bankFrom->id);
            $this->balanceService->syncBankBalance($bankDestiny->id);
        });
    }

    public function deleteBank(int $id, User $user): void
    {
        DB::transaction(function () use ($id, $user) {
            $this->balanceService->syncBankBalance($id);
            $bank = Bank::query()->forUserTenant($user)->lockForUpdate()->findOrFail($id);

            if ((int) $bank->balance !== 0) {
                throw ValidationException::withMessages([
                    'bank' => 'Data akun tidak bisa dihapus karena sisa saldo masih Rp' . number_format($bank->balance, 0, '', '.'),
                ]);
            }
            $bank->delete();
        });
    }

}