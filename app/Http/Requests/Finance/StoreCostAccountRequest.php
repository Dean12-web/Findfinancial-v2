<?php

namespace App\Http\Requests\Finance;

use App\Models\Accounting\Bank;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCostAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        return $user !== null && $user->canAccess('cost_account');
    }

    public function rules(): array
    {
        $user = $this->user();
        $userProjectId = (int) ($user?->project_id ?: ($user?->store?->project_id ?? 0));

        return [
            'name' => ['required', 'string', 'max:50'],
            'sub' => ['nullabe', 'string', 'max:20'],
            'category' => ['required', 'string', Rule::in(Bank::COA_CATEGORIES)],
            'store_id' => [
                'nullable',
                'integer',
                Rule::exists('tb_store', 'id')->where('project_id', $userProjectId),
            ],
        ];
    }
}