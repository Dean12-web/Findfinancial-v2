<?php

namespace App\Http\Requests\Finance;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBankTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        return $user !== null && $user->canAccess('bank');
    }

    protected function prepareForValidation(): void
    {
        $cleanMoney = fn($v) => (int) preg_replace('/[^0-9]/', '', (string) ($v ?? '0'));

        $this->merge([
            'amount' => $cleanMoney($this->input('amount', 0)),
        ]);
    }

    public function rules(): array
    {
        $user = $this->user();
        $userProjectId = (int) ($user?->project_id ?: ($user?->store?->project_id ?? 0));

        $bankExistsRule = Rule::exists('tb_bank', 'id')->where(function ($q) use ($user, $userProjectId) {
            $q->where('category', 'Kas & Bank');
            if ($user->store_id !== null && (int) $user->store_id > 0) {
                $q->where('store_id', (int) $user->store_id);
            } else {
                $q->where('project_id', $userProjectId);
            }
        });

        return [
            'bank_from_id' => ['required', 'integer', $bankExistsRule],
            'bank_destination_id' => ['required', 'integer', 'different:bank_from_id', $bankExistsRule],
            'amount' => ['required', 'integer', 'min:1'],
            'billing_date' => ['required', 'date'],
            'memo' => ['nullable', 'string', 'max:50'],
        ];
    }

    public function messages(): array
    {
        return [
            'bank_destination_id.different' => 'Bank sumber dan tujuan tidak boleh sama.',
            'amount.min' => 'Nominal transfer harus lebih dari Rp.0',
        ];
    }
}