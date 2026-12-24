<?php

namespace App\Http\Requests\Finance;

use Illuminate\Foundation\Http\FormRequest;

class StoreDepositRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        return $user !== null && $user->canAccess('deposit');
    }

    protected function prepareForValidation(): void
    {
        $cleanMoney = fn($v) => (int) preg_replace('/[^0-9]/', '', (string) ($v ?? '0'));

        $items = collect($this->input('items', []))->map(fn($item) => [
            'bank_id' => (int) ($item['bank_id'] ?? 0),
            'amount' => $cleanMoney($item['amount'] ?? 0),
        ])->all();

        $this->merge([
            'items' => $items,
            'format_transaction_id' => $this->filled('format_transaction_id') ? (int) $this->input('format_transaction_id') : null,
        ]);
    }
}