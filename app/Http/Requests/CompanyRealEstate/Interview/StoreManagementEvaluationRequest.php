<?php

namespace App\Http\Requests\CompanyRealEstate\Interview;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreManagementEvaluationRequest extends FormRequest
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
            'decision' => ['required', 'string', Rule::in(['pass', 'on_hold', 'awaited', 'reject'])],
            'remarks' => ['required', 'string', 'min:1', 'max:5000'],
            'candidate_suitability' => ['nullable', 'string', 'max:5000'],
            'strengths' => ['nullable', 'string', 'max:5000'],
            'concerns' => ['nullable', 'string', 'max:5000'],
            'salary_recommendation' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
