<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        return $user !== null && $user->canAccess('expenses');
    }

    protected function prepareForValidation(): void
    {
        $cleanMoney = fn($v) => (int) preg_replace('/[^0-9]/', '', (string) ($v ?? '0'));

        $items = collect($this->input('items', []))->map(fn($item) => [
            'cost_account_id' => (int) ($item['cost_account_id'] ?? 0),
            'amount' => $cleanMoney($item['amount'] ?? 0),
            'description' => $item['description'] ?? null,
        ])->all();

        $this->merge([
            'items' => $items,
            'format_transaction_id' => $this->filled('format_transaction_id') ? (int) $this->input('format_transaction_id') : null,
        ]);
    }

    public function rules(): array
    {
        $user = $this->user();
        $userProjectId = (int) ($user?->project_id ?: ($user?->store?->project_id ?? 0));

        return [
            'bank_id' => [
                'required',
                'integer',
                Rule::exists('tb_bank', 'id')->where(function ($q) use ($user, $userProjectId) {
                    $q->where('category', 'Kas & Bank');
                    if ($user->store_id !== null && (int) $user->store_id > 0) {
                        $q->where('store_id', (int) $user->store_id);
                    } else {
                        $q->where('project_id', $userProjectId);
                    }
                }),
            ],
            'contact_id' => [
                'required',
                'integer',
                Rule::exists('tb_contact', 'id')->where(function ($q) use ($user, $userProjectId) {
                    if ($user->isAdminBranch()) {
                        $q->where('store_id', $user->store_id);
                    } else {
                        $q->where('project_id', $userProjectId);
                    }
                }),
            ],
            'billing_date' => ['required', 'date'],
            'format_transaction_id' => [
                'nullable',
                'integer',
                Rule::exists('tb_format_transaction', 'id')->where('project_id', $userProjectId),
            ],
            'tags' => ['nullable', 'string', 'max:100'],
            'memo' => ['nullable', 'string', 'max:150'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.cost_account_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('tb_bank', 'id')->where(function ($q) use ($user, $userProjectId) {
                    $q->whereNotIn('category', ['Kas & Bank', 'Kartu Kredit', 'kartu Kredit']);
                    if ($user->store_id !== null && (int) $user->store_id > 0) {
                        $q->where('store_id', (int) $user->store_id);
                    } else {
                        $q->where('project_id', $userProjectId);
                    }
                }),
            ],
            'items.*.amount' => ['required', 'integer', 'min:1'],
            'items.*.description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'bank_id.required' => 'Pastikan Sumber dana disertakan.',
            'contact_id.required' => 'Pastikan Penerima disertakan.',
            'items.min' => 'Biaya pengeluaran minimal harus menyertakan 1 akun biaya.',
            'items.*.amount.min' => 'Nominal akun biaya harus lebih dari Rp0.',
        ];
    }
}