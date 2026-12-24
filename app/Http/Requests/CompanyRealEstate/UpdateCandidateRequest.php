<?php

namespace App\Http\Requests\CompanyRealEstate;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCandidateRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reporting_manager_id' => ['required', 'integer', 'min:1'],
            'password' => ['nullable', 'string', 'regex:/^\d{8}$/'],
        ];
    }
}
