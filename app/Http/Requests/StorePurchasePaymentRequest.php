<?php
namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePurchasePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'paid' => (int) preg_replace('/[^0-9]/', '', (string) $this->input('paid', '0')),
            'format_transaction_id' => $this->filled('format_transaction_id') ? (int) $this->input('format_transaction_id') : null,
        ]);
    }

    public function rules(): array
    {
        $user = $this->user();
        $userProjectId = (int) ($user?->project_id ?: ($user?->store?->project_id ?? 0));

        return [
            'order_id' => ['required', 'string', 'max:100'],
            'bank_id' => [
                'required',
                'integer',
                Rule::exists('tb_bank', 'id')->where(function ($q) use ($user, $userProjectId) {
                    $q->where('category', 'Kas & Bank');
                    if ($user?->store_id !== null && $user->store_id > 0) {
                        $q->where('store_id', $user->store_id);
                    } else {
                        $q->where('project_id', $userProjectId);
                    }
                }),
            ],
            'paid' => ['required', 'integer', 'min:1'],
            'billing_date' => ['required', 'date'],
            'format_transaction_id' => [
                'nullable',
                'integer',
                Rule::exists('tb_format_transaction', 'id')->where('project_id', $userProjectId),
            ],
            'tags' => ['nullable', 'string', 'max:50'],
            'memo' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'bank_id.required' => 'Pastikan sumber dana kas/bank sudah ditentukan.',
            'bank_id.exists' => 'Rekening kas/bank tidak valid atau bukan milik cabang/proyek Anda.',
            'paid.min' => 'Nominal pembayaran harus lebih dari Rp0.',
        ];
    }
}