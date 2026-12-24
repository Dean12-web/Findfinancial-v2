<?php

namespace App\Http\Requests\Finance;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBankRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        return $user !== null && $user->canAccess('bank');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:50'],
            'sub' => ['nullable', 'string', 'max:20'],
            'category' => ['required', 'string', Rule::in(['Kas & Bank', 'Kartu Kredit', 'kartu Kredit'])],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Nama akun Kas & Bank wajib diisi.',
            'name.max' => 'Nama akun maksimal 50 karakter.',
            'sub.max' => 'Sub akun maksimal 20 karakter.',
            'category.required' => 'Kategori akun wajib dipilih.',
            'category.in' => 'Kategori akun harus Kas & Bank atau Kartu Kredit.',
        ];
    }
}