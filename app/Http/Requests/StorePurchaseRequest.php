<?php
namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role_user, ['admin', 'superadmin'], true);
    }

    protected function prepareForValidation(): void
    {
        $cleanMoney = fn($v) => (int) preg_replace('/[^0-9]/', '', (string) ($v ?? '0'));

        $this->merge([
            'paid' => $cleanMoney($this->input('paid')),
            'shipping_cost' => $cleanMoney($this->input('shipping_cost')),
            'discount_value' => $cleanMoney($this->input('discount_value')),
            'format_transaction_id' => $this->filled('format_transaction_id') ? (int) $this->input('format_transaction_id') : null,
        ]);
    }

    public function rules(): array
    {
        $user = $this->user();
        $userProjectId = (int) ($user?->project_id ?: ($user->store?->project_id ?? 0));

        return [
            'supplier_id' => [
                'required',
                'integer',
                Rule::exists('tb_contact', 'id')->where(
                    fn($q) => $q->where('project_id', $userProjectId)->where('role_user', 'supplier')
                ),
            ],
            'warehouse_id' => [
                'required',
                'integer',
                Rule::exists('tb_warehouse', 'id')->where('project_id', $userProjectId),
            ],
            'bank_id' => [
                'required',
                'integer',
                Rule::exists('tb_bank', 'id')->where('project_id', $userProjectId)->where('category', 'Kas & Bank'),
            ],
            'billing_date' => ['required', 'date'],
            'billing_due_date' => ['required', 'date', 'after_or_equal:billing_date'],
            'billing_address' => ['nullable', 'string', 'max:500'],
            'shipping_address' => ['nullable', 'string', 'max:500'],
            'shipping_date' => ['nullable', 'date'],
            'shipping_option' => ['nullable', 'string', 'max:100'],
            'shipping_cost' => ['nullable', 'integer', 'min:0'],
            'format_transaction_id' => [
                'nullable',
                'integer',
                Rule::exists('tb_format_transaction', 'id')->where('project_id', $userProjectId),
            ],
            'tags' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:500'],
            'memo' => ['nullable', 'string', 'max:500'],
            'discount_type' => ['required', Rule::in(['percentage', 'amount'])],
            'discount_value' => ['required', 'integer', 'min:0'],
            'paid' => ['required', 'integer', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:tb_product,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.price_buy' => ['required', 'integer', 'min:0'],
            'items.*.discount_type' => ['nullable', Rule::in(['percentage', 'nominal'])],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}