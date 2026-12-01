<?php

namespace App\Http\Requests\CompanyRealEstate\Interview;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RespondHiringApprovalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:100'],
            'action' => ['required', 'string', Rule::in(['approve', 'reject'])],
            'remarks' => ['required_if:action,reject', 'nullable', 'string', 'max:2000'],
        ];
    }
}
